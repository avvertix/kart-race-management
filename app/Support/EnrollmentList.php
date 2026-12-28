<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EnrollmentPaymentFilter;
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
 * The Enrollments the organizer works through, of one championship or of all of them: the full list, filtered by status
 * and payment, with those submitted by default, or only those in a step.
 */
class EnrollmentList
{
    /**
     * The value of the status filter for the Enrollments in any status.
     */
    public const ANY_STATUS = 'all';

    private const PER_PAGE = 50;

    private const SESSION_KEY = 'enrollments.list';

    /**
     * @param  ?Championship  $championship  The championship whose page shows the list, null on the page of all of them
     * @param  ?Championship  $filter  The championship chosen on the page of all of them
     * @param  ?EnrollmentStep  $step  The step shown, null for the full list
     * @param  ?EnrollmentStatus  $status  The status the full list is filtered by, null for any
     * @param  LengthAwarePaginator<int, Enrollment>  $enrollments
     * @param  array<string, array<int, int>>  $idsByStep
     * @param  array<string, int>  $countsByStatus
     */
    private function __construct(
        public readonly ?Championship $championship,
        public readonly ?Championship $filter,
        public readonly ?EnrollmentStep $step,
        public readonly ?EnrollmentStatus $status,
        public readonly ?EnrollmentPaymentFilter $payment,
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
            'status' => ['nullable', Rule::in([self::ANY_STATUS, ...array_column(EnrollmentStatus::cases(), 'value')])],
            'payment' => ['nullable', Rule::enum(EnrollmentPaymentFilter::class)],
            'championship' => ['nullable', 'string', Rule::exists(Championship::class, 'uuid')],
        ]);

        $filter = $championship === null && $request->filled('championship')
            ? Championship::query()->where('uuid', $request->query('championship'))->firstOrFail()
            : null;

        $scope = Enrollment::query()
            ->when($championship ?? $filter, fn (Builder $query, Championship $only) => $query->where('championship_id', $only->getKey()));

        $step = $request->enum('step', EnrollmentStep::class);
        $status = $request->query('status') === self::ANY_STATUS
            ? null
            : $request->enum('status', EnrollmentStatus::class) ?? EnrollmentStatus::Submitted;
        $payment = $request->enum('payment', EnrollmentPaymentFilter::class);
        $idsByStep = self::idsByStep($scope->clone());

        $query = $scope->clone()
            ->with(['championship', 'licence.licenceRequest', 'licenceRequest.documents', 'licenceRequest.changeRequests', 'option', 'reservations', 'payments'])
            ->orderByDesc(Championship::query()->select('start_at')->whereColumn('championships.id', 'enrollments.championship_id'))
            ->orderBy('championship_id')
            ->when(
                $step,
                fn (Builder $query, EnrollmentStep $step) => $query->whereKey($idsByStep[$step->value] ?? [])->oldest()->oldest('id'),
                fn (Builder $query) => $query
                    ->when($status, fn (Builder $query, EnrollmentStatus $status) => $query->where('status', $status))
                    ->when($payment === EnrollmentPaymentFilter::Due, fn (Builder $query) => $query->active()->whereIn('payment_status', [EnrollmentPaymentStatus::AwaitingPayment, EnrollmentPaymentStatus::DepositPaid]))
                    ->when($payment === EnrollmentPaymentFilter::Overdue, fn (Builder $query) => $query->overdue())
                    ->tap(EnrollmentActivity::latestFirst(...)),
            );

        $enrollments = $query->paginate(self::PER_PAGE);

        // Working through the last page empties it: going back to it shows the page before, not an empty list.
        if ($enrollments->isEmpty() && $enrollments->currentPage() > 1) {
            $enrollments = $query->paginate(self::PER_PAGE, page: $enrollments->lastPage());
        }

        $enrollments->withQueryString();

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

        return new self($championship, $filter, $step, $status, $payment, $enrollments, $idsByStep, $countsByStatus);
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

        return route('championships.enrollments.index', [$enrollment->championship, 'status' => $enrollment->status->value]);
    }

    /**
     * The name of the list shown.
     */
    public function title(): string
    {
        return $this->step?->label() ?? (string) __('All enrollments');
    }

    /**
     * How many Enrollments are in the step.
     */
    public function count(EnrollmentStep $step): int
    {
        return count($this->idsByStep[$step->value] ?? []);
    }

    /**
     * How many Enrollments are in the status, or in any.
     */
    public function countInStatus(?EnrollmentStatus $status): int
    {
        return $status === null ? array_sum($this->countsByStatus) : $this->countsByStatus[$status->value] ?? 0;
    }

    /**
     * The first step with Enrollments in it, other than the one shown, to go to from an empty list.
     */
    public function nextWithWork(): ?EnrollmentStep
    {
        foreach (EnrollmentStep::cases() as $step) {
            if ($step !== $this->step && $this->count($step) > 0) {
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
        return $this->countInStatus(null) === 0;
    }

    /**
     * The address of the step, or of the full list, on the same page and for the same championship.
     */
    public function url(?EnrollmentStep $step = null): string
    {
        return $this->championship === null
            ? route('enrollments.index', array_filter(['championship' => $this->filter?->uuid, 'step' => $step?->value]))
            : route('championships.enrollments.index', array_filter([$this->championship, 'step' => $step?->value]));
    }

    /**
     * The address of the same step, or of the full list with the same filters, on the page of the championship.
     */
    public function urlIn(Championship $championship): string
    {
        return route('championships.enrollments.index', array_filter([
            $championship,
            ...$this->step !== null
                ? ['step' => $this->step->value]
                : ['status' => $this->status->value ?? self::ANY_STATUS, 'payment' => $this->payment?->value],
        ]));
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
                ->orWhere('payment_status', EnrollmentPaymentStatus::PaymentSubmitted))
            ->with(['championship', 'licence.licenceRequest', 'licenceRequest.documents', 'licenceRequest.changeRequests', 'option', 'payments', 'reservations'])
            ->get();

        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->steps() as $step) {
                $ids[$step->value][] = $enrollment->getKey();
            }
        }

        return $ids;
    }
}
