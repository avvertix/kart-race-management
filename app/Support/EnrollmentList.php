<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStep;
use App\Models\Championship;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * The Enrollments the organizer works through, of one championship or of all of them: those in a step, ready to confirm
 * by default, or in a status.
 */
class EnrollmentList
{
    private const SESSION_KEY = 'enrollments.list';

    /**
     * @param  ?Championship  $championship  The championship whose page shows the list, null on the page of all of them
     * @param  ?Championship  $filter  The championship chosen on the page of all of them
     * @param  LengthAwarePaginator<int, Enrollment>  $enrollments
     * @param  array<string, array<int, int>>  $idsByStep
     * @param  array<string, int>  $countsByStatus
     */
    private function __construct(
        public readonly ?Championship $championship,
        public readonly ?Championship $filter,
        public readonly EnrollmentStep|EnrollmentStatus $current,
        public readonly LengthAwarePaginator $enrollments,
        private readonly array $idsByStep,
        private readonly array $countsByStatus,
    ) {}

    /**
     * The list the request asks for. The user's session keeps its address, see backUrl().
     */
    public static function for(Request $request, ?Championship $championship = null): self
    {
        $request->validate([
            'step' => ['nullable', Rule::enum(EnrollmentStep::class)],
            'status' => ['nullable', Rule::enum(EnrollmentStatus::class)],
            'championship' => ['nullable', 'string', Rule::exists(Championship::class, 'uuid')],
        ]);

        $filter = $championship === null && $request->filled('championship')
            ? Championship::query()->where('uuid', $request->query('championship'))->firstOrFail()
            : null;

        $scope = Enrollment::query()
            ->when($championship ?? $filter, fn (Builder $query, Championship $only) => $query->where('championship_id', $only->getKey()));

        $current = $request->enum('status', EnrollmentStatus::class) ?? $request->enum('step', EnrollmentStep::class) ?? EnrollmentStep::Ready;
        $idsByStep = self::idsByStep($scope->clone());

        $enrollments = $scope->clone()
            ->when(
                $current instanceof EnrollmentStatus,
                fn (Builder $query) => $query->where('status', $current),
                fn (Builder $query) => $query->whereKey($idsByStep[$current->value] ?? []),
            )
            ->with(['championship', 'licence.licenceRequest', 'licenceRequest', 'competitorLicence', 'reservations', 'payments'])
            ->orderByDesc(Championship::query()->select('start_at')->whereColumn('championships.id', 'enrollments.championship_id'))
            ->orderBy('championship_id')
            ->oldest()
            ->oldest('id')
            ->paginate(50)
            ->withQueryString();

        $countsByStatus = $scope->clone()
            ->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $request->session()->put(self::SESSION_KEY, [
            'championship_id' => $championship?->getKey(),
            'url' => $request->fullUrl(),
        ]);

        return new self($championship, $filter, $current, $enrollments, $idsByStep, $countsByStatus);
    }

    /**
     * The list the organizer opened the Enrollment from, or its championship's when they came from elsewhere.
     */
    public static function backUrl(Request $request, Enrollment $enrollment): string
    {
        $last = $request->session()->get(self::SESSION_KEY);

        if ($last !== null && in_array($last['championship_id'], [null, $enrollment->championship_id], true)) {
            return $last['url'];
        }

        return route('championships.enrollments.index', [$enrollment->championship, ...self::parameters($enrollment->status)]);
    }

    /**
     * The query parameter that selects the step or status.
     *
     * @return array<string, string>
     */
    public static function parameters(EnrollmentStep|EnrollmentStatus $entry): array
    {
        return [$entry instanceof EnrollmentStatus ? 'status' : 'step' => $entry->value];
    }

    /**
     * The entries of the menu by group. Licences that can't be enrolled are rare, so their step shows only when needed.
     *
     * @return array<string, array<int, EnrollmentStep|EnrollmentStatus>>
     */
    public function menu(): array
    {
        return [
            (string) __('Your turn') => EnrollmentStep::yourTurn(),
            (string) __('Waiting') => EnrollmentStep::waiting(),
            (string) __('Follow up') => array_values(array_filter(
                EnrollmentStep::followUp(),
                fn (EnrollmentStep $step): bool => $step !== EnrollmentStep::LicenceNotValid || $step === $this->current || $this->count($step) > 0,
            )),
            (string) __('By status') => EnrollmentStatus::cases(),
        ];
    }

    /**
     * How many Enrollments are in the step or status.
     */
    public function count(EnrollmentStep|EnrollmentStatus $entry): int
    {
        return $entry instanceof EnrollmentStatus
            ? $this->countsByStatus[$entry->value] ?? 0
            : count($this->idsByStep[$entry->value] ?? []);
    }

    /**
     * The first step of the organizer's turn with Enrollments in it, other than the one shown, to go to from an empty
     * list.
     */
    public function nextWithWork(): ?EnrollmentStep
    {
        foreach (EnrollmentStep::yourTurn() as $step) {
            if ($step !== $this->current && $this->count($step) > 0) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Whether there is no Enrollment at all, in any status.
     */
    public function isEmpty(): bool
    {
        return array_sum($this->countsByStatus) === 0;
    }

    /**
     * The address of the step or status, on the same page and for the same championship.
     */
    public function url(EnrollmentStep|EnrollmentStatus $entry): string
    {
        return $this->championship === null
            ? route('enrollments.index', array_filter(['championship' => $this->filter?->uuid, ...self::parameters($entry)]))
            : route('championships.enrollments.index', [$this->championship, ...self::parameters($entry)]);
    }

    /**
     * The Enrollments in each step. What is missing depends on the holder, which is encrypted, so the steps are found in
     * PHP among the Enrollments still to process.
     *
     * @param  Builder<Enrollment>  $query
     * @return array<string, array<int, int>>
     */
    private static function idsByStep(Builder $query): array
    {
        $ids = [];

        $enrollments = $query->active()
            ->where(fn (Builder $query) => $query
                ->where('status', EnrollmentStatus::Submitted)
                ->orWhere('payment_status', EnrollmentPaymentStatus::PaymentSubmitted)
                ->orWhere(fn (Builder $query) => $query->overdue()))
            ->with(['championship', 'licence.licenceRequest', 'licenceRequest', 'payments'])
            ->get();

        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->steps() as $step) {
                $ids[$step->value][] = $enrollment->getKey();
            }
        }

        return $ids;
    }
}
