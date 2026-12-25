<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Enrollments\RecordEnrollmentPayment;
use App\Data\HolderData;
use App\Enums\BibReservationStatus;
use App\Enums\EnrollmentPaymentFilter;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStep;
use App\Enums\LicenceRequestStatus;
use App\Enums\LicenceRole;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\PaymentChannelType;
use App\Models\User;
use App\Support\EnrollmentList;
use Database\Factories\LicenceFactory;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class EnrollmentListTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<int, EnrollmentStep>}>
     */
    public static function enrollmentsAndSteps(): array
    {
        $verified = ['verified_at' => '2026-01-01'];

        return [
            'nothing missing' => [[], $verified, [EnrollmentStep::Ready]],
            'declared licence' => [[], ['verified_at' => null], [EnrollmentStep::Licence]],
            'payment proof' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted], $verified, [EnrollmentStep::PaymentProof]],
            'not paid' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment], $verified, []],
            'not paid with a declared licence' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment], ['verified_at' => null], [EnrollmentStep::Licence]],
            'payment proof with a declared licence' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted], ['verified_at' => null], [EnrollmentStep::PaymentProof, EnrollmentStep::Licence]],
            'confirmed with a payment proof' => [['status' => EnrollmentStatus::Confirmed, 'amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted], $verified, [EnrollmentStep::PaymentProof]],
            'mechanic licence' => [[], [...$verified, 'role' => LicenceRole::Mechanic], []],
            'licence of another year' => [[], [...$verified, 'validity_year' => 2001], []],
            'confirmed' => [['status' => EnrollmentStatus::Confirmed], $verified, []],
            'withdrawn' => [['status' => EnrollmentStatus::Withdrawn], $verified, []],
        ];
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: array<int, EnrollmentStep>}>
     */
    public static function requestStatusesAndSteps(): array
    {
        return [
            'started' => [['status' => LicenceRequestStatus::Draft], 'draft', []],
            'details to check' => [['status' => LicenceRequestStatus::Submitted], 'to_check', [EnrollmentStep::Licence]],
            'documents missing' => [['status' => LicenceRequestStatus::Submitted, 'details_viewed_at' => '2026-11-05 10:00'], 'waiting_requester', []],
            'verified' => [['status' => LicenceRequestStatus::Verified], 'verified', [EnrollmentStep::Licence]],
            'with the provider' => [['status' => LicenceRequestStatus::Forwarded], 'forwarded', [EnrollmentStep::Licence]],
            'rejected' => [['status' => LicenceRequestStatus::Rejected], 'rejected', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $enrollment
     * @param  array<string, mixed>  $licence
     * @param  array<int, EnrollmentStep>  $steps
     */
    #[DataProvider('enrollmentsAndSteps')]
    public function test_an_enrollment_is_in_every_step_the_organizer_can_act_on(array $enrollment, array $licence, array $steps): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();
        Enrollment::factory()->for($championship)->create([
            ...$enrollment,
            'licence_id' => Licence::factory()->create(['holder' => $this->adult('Anna', 'Listed'), 'validity_year' => $championship->start_at->year, ...$licence]),
        ]);
        $organizer = User::factory()->organizer()->create();

        $listedIn = array_values(array_filter(
            EnrollmentStep::cases(),
            fn (EnrollmentStep $step) => str_contains((string) $this->actingAs($organizer)->get(route('enrollments.index', ['step' => $step->value]))->assertOk()->getContent(), 'Anna Listed'),
        ));

        $this->assertSame($steps, $listedIn);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, EnrollmentStep>  $steps
     */
    #[DataProvider('requestStatusesAndSteps')]
    public function test_a_licence_request_is_a_step_only_while_the_organizer_can_act_on_it(array $attributes, string $label, array $steps): void
    {
        $licenceRequest = LicenceRequest::factory()->submitted()->create();
        $enrollment = Enrollment::factory()->waitingFor($licenceRequest)->create();
        $licenceRequest->update($attributes);

        $this->assertSame($steps, $enrollment->fresh()->steps());

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index'))
            ->assertOk()
            ->assertSee(__("licences.request_status_short.{$label}"));
    }

    public function test_only_a_pending_race_number_is_to_confirm(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();
        $picked = $this->readyEnrollment($championship, 'Anna', 'Picked');
        $confirmed = $this->readyEnrollment($championship, 'Bruno', 'Settled');
        BibReservation::factory()->for($championship)->pending()->create(['enrollment_id' => $picked->getKey(), 'bib' => 11]);
        BibReservation::factory()->for($championship)->create(['enrollment_id' => $confirmed->getKey(), 'bib' => 12, 'status' => BibReservationStatus::Confirmed]);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index', ['step' => EnrollmentStep::RaceNumber->value]))
            ->assertOk()
            ->assertSee('Anna Picked')
            ->assertDontSee('Bruno Settled');
    }

    public function test_an_underage_driver_without_a_competitor_is_not_ready_and_shows_it(): void
    {
        $holder = LicenceFactory::holder('Luca', 'Rossi');
        $holder->birth_date = now()->subYears(12)->toDateString();

        $enrollment = Enrollment::factory()
            ->for(Championship::factory()->openForEnrollment(requiresCompetitor: true))
            ->create(['licence_id' => Licence::factory()->verified()->create(['holder' => $holder])]);

        $this->assertSame([], $enrollment->steps());

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index'))
            ->assertSee(__('Competitor missing'));
    }

    public function test_the_organizer_sees_the_enrollments_of_all_championships_and_filters_one(): void
    {
        $current = Championship::factory()->openForEnrollment()->create(['title' => 'Current season']);
        $switchedOff = Championship::factory()->create(['title' => 'Enrollment switched off']);
        $this->readyEnrollment($current, 'Anna', 'First');
        $this->readyEnrollment($switchedOff, 'Bruno', 'Second');
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('dashboard'))
            ->assertSee(route('enrollments.index'));

        $this->actingAs($organizer)
            ->get(route('enrollments.index'))
            ->assertOk()
            ->assertSee(['Anna First', 'Bruno Second'])
            ->assertDontSee(__('Confirm enrollment'));

        $this->actingAs($organizer)
            ->get(route('enrollments.index', ['championship' => (string) $current->uuid]))
            ->assertSee('Anna First')
            ->assertDontSee('Bruno Second')
            ->assertSee(route('enrollments.index', ['championship' => (string) $current->uuid, 'step' => EnrollmentStep::PaymentProof->value]));
    }

    public function test_an_empty_step_leads_to_the_next_one_with_enrollments_to_process(): void
    {
        $this->readyEnrollment(Championship::factory()->openForEnrollment()->create(), 'Anna', 'First');
        $readyUrl = route('enrollments.index', ['step' => EnrollmentStep::Ready->value]);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index', ['step' => EnrollmentStep::PaymentProof->value]))
            ->assertOk()
            ->assertSee(__('This step is done'))
            ->assertSee('href="'.$readyUrl.'"', false)
            ->assertSee(__('Next: :step (:count)', ['step' => EnrollmentStep::Ready->label(), 'count' => 1]))
            ->assertSee(EnrollmentStep::Ready->label());

        $this->actingAs(User::factory()->organizer()->create())
            ->get($readyUrl)
            ->assertSee('Anna First')
            ->assertDontSee(__('Next: :step (:count)', ['step' => EnrollmentStep::Ready->label(), 'count' => 1]));
    }

    public function test_a_championship_lists_only_its_enrollments_also_once_enrollment_is_switched_off(): void
    {
        $switchedOff = Championship::factory()->create();
        $this->readyEnrollment($switchedOff, 'Anna', 'First');
        $this->readyEnrollment(Championship::factory()->openForEnrollment()->create(), 'Bruno', 'Second');

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.enrollments.index', $switchedOff))
            ->assertOk()
            ->assertSee('Anna First')
            ->assertDontSee('Bruno Second')
            ->assertDontSee(route('championships.enrollments.create', $switchedOff));
    }

    public function test_the_enrollment_page_goes_back_to_the_list_it_was_opened_from(): void
    {
        $enrollment = $this->readyEnrollment(Championship::factory()->openForEnrollment()->create(), 'Anna', 'First');
        $other = $this->readyEnrollment(Championship::factory()->openForEnrollment()->create(), 'Bruno', 'Second');
        $ownList = route('championships.enrollments.index', [$enrollment->championship, 'status' => EnrollmentStatus::Submitted->value]);
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)->get(route('enrollments.show', $enrollment))->assertSee($ownList);

        $allList = route('enrollments.index', ['step' => EnrollmentStep::Ready->value]);
        $this->get($allList);
        $this->post(route('enrollments.confirm', $enrollment));
        $this->get(route('enrollments.show', $enrollment))->assertSee($allList);

        $otherList = route('championships.enrollments.index', [$other->championship, 'step' => EnrollmentStep::Ready->value]);
        $this->get($otherList);
        $this->get(route('enrollments.show', $other))->assertSee($otherList);
        $this->get(route('enrollments.show', $enrollment))->assertDontSee($otherList);
    }

    public function test_only_organizers_with_early_access_list_all_enrollments(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('enrollments.index'))
            ->assertForbidden();
    }

    public function test_an_unknown_step_or_championship_is_refused(): void
    {
        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index', ['step' => 'unknown', 'status' => 'unknown', 'payment' => 'unknown', 'championship' => 'unknown']))
            ->assertSessionHasErrors(['step', 'status', 'payment', 'championship']);
    }

    public function test_the_full_list_shows_those_in_progress_and_filters_by_status_and_payment(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();
        $this->readyEnrollment($championship, 'Anna', 'Settled');
        $this->readyEnrollment($championship, 'Bruno', 'Unpaid')->update(['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment]);
        $this->readyEnrollment($championship, 'Carla', 'Proof')->update(['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted]);
        $this->readyEnrollment($championship, 'Dario', 'Overdue')->update(['status' => EnrollmentStatus::Confirmed, 'amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::DepositPaid, 'balance_due_on' => '2020-01-01']);
        $this->readyEnrollment($championship, 'Elena', 'Gone')->update(['status' => EnrollmentStatus::Withdrawn, 'amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment]);

        $this->assertListed(['Anna Settled', 'Bruno Unpaid', 'Carla Proof'], []);
        $this->assertListed(['Elena Gone'], ['status' => EnrollmentStatus::Withdrawn->value]);
        $this->assertListed(['Anna Settled', 'Bruno Unpaid', 'Carla Proof', 'Dario Overdue', 'Elena Gone'], ['status' => EnrollmentList::ANY_STATUS]);
        $this->assertListed(['Bruno Unpaid'], ['payment' => EnrollmentPaymentFilter::Due->value]);
        $this->assertListed(['Bruno Unpaid', 'Dario Overdue'], ['status' => EnrollmentList::ANY_STATUS, 'payment' => EnrollmentPaymentFilter::Due->value]);
        $this->assertListed(['Dario Overdue'], ['status' => EnrollmentList::ANY_STATUS, 'payment' => EnrollmentPaymentFilter::Overdue->value]);
    }

    public function test_the_full_list_starts_with_the_latest_activity_and_says_what_it_was(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();

        $this->travelTo('2026-11-01 10:00');
        $paid = $this->readyEnrollment($championship, 'Anna', 'Paid');
        $numbered = $this->readyEnrollment($championship, 'Bruno', 'Numbered');
        $licenceRequest = LicenceRequest::factory()->submitted()->create(['holder' => $this->adult('Carla', 'Requested')]);
        Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create();

        $this->travelTo('2026-11-02 10:00');
        $this->readyEnrollment($championship, 'Dario', 'Quiet');

        $this->travelTo('2026-11-03 10:00');
        $licenceRequest->update(['details_viewed_at' => now()]);

        $this->travelTo('2026-11-04 10:00');
        BibReservation::factory()->for($championship)->pending()->create(['enrollment_id' => $numbered->getKey(), 'bib' => 11]);

        $this->travelTo('2026-11-05 10:00');
        $paid->update(['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment]);
        app(RecordEnrollmentPayment::class)($paid, User::factory()->organizer()->create(), PaymentChannelType::CASH, 9000);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Anna Paid', __('Payment confirmed'),
                'Bruno Numbered', __('Race number picked'),
                'Carla Requested', 'Licence request waiting for the driver',
                'Dario Quiet', __('Enrollment submitted'),
            ]);
    }

    public function test_the_list_has_fifty_enrollments_a_page_and_goes_back_to_the_last_page_with_some(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();

        foreach (range(1, 51) as $position) {
            $this->readyEnrollment($championship, 'Driver', "Number{$position}End");
        }

        $step = ['step' => EnrollmentStep::Ready->value];
        $this->actingAs(User::factory()->organizer()->create());

        $this->get(route('enrollments.index', $step))
            ->assertOk()
            ->assertSee(['Number1End', 'Number50End'])
            ->assertDontSee('Number51End')
            ->assertSee(route('enrollments.index', [...$step, 'page' => 2]));

        foreach ([2, 3] as $page) {
            $this->get(route('enrollments.index', [...$step, 'page' => $page]))
                ->assertOk()
                ->assertSee('Number51End')
                ->assertDontSee('Number50End')
                ->assertDontSee(__('This step is done'));
        }
    }

    public function test_the_number_of_queries_does_not_grow_with_the_enrollments(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create();
        $organizer = User::factory()->organizer()->create();

        $this->readyEnrollment($championship, 'Anna', 'First');
        $this->readyEnrollment($championship, 'Bruno', 'Second');
        $this->actingAs($organizer)->get(route('enrollments.index'))->assertOk();
        $withTwo = $this->countQueriesOfTheList();

        $this->readyEnrollment($championship, 'Carla', 'Third');
        $this->readyEnrollment($championship, 'Dario', 'Fourth');

        $this->assertSame($withTwo, $this->countQueriesOfTheList());
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<string, string>  $filters
     */
    private function assertListed(array $names, array $filters): void
    {
        $content = (string) $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.index', $filters))
            ->assertOk()
            ->getContent();

        $listed = array_values(array_filter(
            ['Anna Settled', 'Bruno Unpaid', 'Carla Proof', 'Dario Overdue', 'Elena Gone'],
            fn (string $name): bool => str_contains($content, $name),
        ));

        $this->assertSame($names, $listed);
    }

    private function countQueriesOfTheList(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('enrollments.index', ['status' => EnrollmentStatus::Submitted->value]))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    private function adult(string $firstName, string $lastName): HolderData
    {
        $holder = LicenceFactory::holder($firstName, $lastName);
        $holder->birth_date = now()->subYears(30)->toDateString();

        return $holder;
    }

    private function readyEnrollment(Championship $championship, string $firstName, string $lastName): Enrollment
    {
        return Enrollment::factory()->for($championship)->create([
            'licence_id' => Licence::factory()->verified()->create([
                'holder' => $this->adult($firstName, $lastName),
                'validity_year' => $championship->start_at->year,
            ]),
        ]);
    }
}
