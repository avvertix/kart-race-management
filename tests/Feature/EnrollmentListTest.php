<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\HolderData;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStep;
use App\Enums\LicenceRole;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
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
            'declared licence' => [[], ['verified_at' => null], [EnrollmentStep::LicenceToVerify]],
            'payment proof' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted], $verified, [EnrollmentStep::PaymentProof]],
            'not paid' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment], $verified, [EnrollmentStep::Payment]],
            'not paid with a declared licence' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment], ['verified_at' => null], [EnrollmentStep::LicenceToVerify, EnrollmentStep::Payment]],
            'balance overdue' => [['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::DepositPaid, 'balance_due_on' => '2020-01-01'], $verified, [EnrollmentStep::Payment, EnrollmentStep::Overdue]],
            'confirmed with the balance overdue' => [['status' => EnrollmentStatus::Confirmed, 'amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::DepositPaid, 'balance_due_on' => '2020-01-01'], $verified, [EnrollmentStep::Overdue]],
            'mechanic licence' => [[], [...$verified, 'role' => LicenceRole::Mechanic], [EnrollmentStep::LicenceNotValid]],
            'licence of another year' => [[], [...$verified, 'validity_year' => 2001], [EnrollmentStep::LicenceNotValid]],
            'confirmed' => [['status' => EnrollmentStatus::Confirmed], $verified, []],
            'withdrawn' => [['status' => EnrollmentStatus::Withdrawn], $verified, []],
        ];
    }

    /**
     * @param  array<string, mixed>  $enrollment
     * @param  array<string, mixed>  $licence
     * @param  array<int, EnrollmentStep>  $steps
     */
    #[DataProvider('enrollmentsAndSteps')]
    public function test_an_enrollment_is_in_every_step_it_needs(array $enrollment, array $licence, array $steps): void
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

    public function test_an_enrollment_waiting_for_its_licence_is_in_the_licence_requests(): void
    {
        $enrollment = Enrollment::factory()->waitingFor(LicenceRequest::factory()->submitted()->create())->create();

        $this->assertSame([EnrollmentStep::LicenceRequest], $enrollment->steps());
    }

    public function test_an_underage_driver_without_a_competitor_is_in_the_missing_competitor_step(): void
    {
        $holder = LicenceFactory::holder('Luca', 'Rossi');
        $holder->birth_date = now()->subYears(12)->toDateString();

        $enrollment = Enrollment::factory()
            ->for(Championship::factory()->openForEnrollment(requiresCompetitor: true))
            ->create(['licence_id' => Licence::factory()->verified()->create(['holder' => $holder])]);

        $this->assertSame([EnrollmentStep::Competitor], $enrollment->steps());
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
            ->assertSee(route('enrollments.index', ['championship' => (string) $current->uuid, 'step' => EnrollmentStep::Payment->value]));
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
            ->assertSee('<option value="'.route('enrollments.index', ['step' => EnrollmentStep::PaymentProof->value]).'" selected>', false)
            ->assertSee(EnrollmentStep::Ready->label().' (1)');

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
            ->get(route('enrollments.index', ['step' => 'unknown', 'championship' => 'unknown']))
            ->assertSessionHasErrors(['step', 'championship']);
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
