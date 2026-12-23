<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\Championship;
use App\Models\Enrollment;
use App\Support\EnrollmentProgress;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

/**
 * The dashboard section proposing the championships open for enrollment, and listing the signed-in User's Enrollments
 * in this season's and future championships: the active ones with their next step, then the withdrawn and rejected
 * ones. Shown to Users allowed to enroll.
 */
class DriverEnrollments extends Component
{
    /**
     * How many of the User's Enrollments are listed.
     */
    private const ENROLLMENTS_LIMIT = 10;

    /** @var Collection<int, Championship> */
    public Collection $openChampionships;

    /** @var Collection<int, Enrollment> */
    public Collection $enrollments;

    public function __construct(int $limit = 5)
    {
        $user = auth()->user();

        if ($user !== null && ! $user->can('create', Enrollment::class)) {
            $user = null;
        }

        $this->openChampionships = $user === null ? new Collection : Championship::openForEnrollment($limit);

        $this->enrollments = $user === null ? new Collection : Enrollment::query()
            ->where('user_id', $user->getKey())
            ->whereHas('championship', fn ($query) => $query->where(fn ($query) => $query->whereNull('end_at')->orWhere('end_at', '>=', today()->startOfYear())))
            ->with(['championship', 'licence', 'licenceRequest.documents', 'licenceRequest.changeRequests', 'reservations', 'payments', 'option', 'competitorLicence'])
            ->latest()
            ->take(self::ENROLLMENTS_LIMIT)
            ->get();
    }

    public function shouldRender(): bool
    {
        return $this->openChampionships->isNotEmpty() || $this->enrollments->isNotEmpty();
    }

    public function render(): View|Closure|string
    {
        $user = auth()->user();
        [$active, $closed] = $this->enrollments->partition(fn (Enrollment $enrollment) => $enrollment->status->isActive());

        return view('components.driver-enrollments', [
            'timezone' => config('races.timezone'),
            'activeEnrollments' => $active->values(),
            'closedEnrollments' => $closed->values(),
            'progress' => $this->enrollments->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->getKey() => EnrollmentProgress::of($enrollment, $user)]),
            'enrolledChampionships' => $active->pluck('championship_id')->unique()->all(),
        ]);
    }
}
