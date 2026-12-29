<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\LicenceRequests\RejectLicenceRequest;
use App\Data\LicenceSettingsData;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestStatus;
use App\Livewire\LicenceRequestForm;
use App\Models\Championship;
use App\Models\DriverLicence;
use App\Models\Enrollment;
use App\Models\EnrollmentOption;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\Sex;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class RenewWhileEnrollingTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-05 10:00');
    }

    public function test_renewing_while_enrolling_creates_the_request_and_the_enrollment_waiting_for_it(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $previous = Licence::factory()->for($user)->create(['validity_year' => 2026, 'number' => 'A200001']);

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertSee('value="renew:'.$previous->ulid.'"', false)
            ->assertSee('Renew for 2027');

        $response = $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:'.$previous->ulid]);

        $licenceRequest = LicenceRequest::query()->sole();
        $enrollment = $championship->enrollments()->sole();

        $response->assertRedirect(route('my-enrollments.show', $enrollment))
            ->assertSessionHas('enrollment.arrival', 'enrolled')
            ->assertSessionMissing('flash.banner');

        $this->assertSame(LicenceRequestStatus::Draft, $licenceRequest->status);
        $this->assertSame(2027, $licenceRequest->validity_year);
        $this->assertSame('A200001', $licenceRequest->previous_licence_number);
        $this->assertTrue($enrollment->licenceRequest->is($licenceRequest));

        $this->actingAs($user)
            ->withSession(['enrollment.arrival' => 'enrolled'])
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSeeInOrder(['Enrollment submitted, not complete yet.', 'A200001', 'Holder', 'To do'])
            ->assertSeeLivewire(LicenceRequestForm::class);

        $this->actingAs($user)
            ->get(route('licence-requests.show', $licenceRequest))
            ->assertRedirect(route('my-enrollments.show', $enrollment));
    }

    public function test_a_licence_no_option_is_offered_to_cannot_be_renewed_while_enrolling(): void
    {
        config(['races.organizer.email' => 'organizer@example.com']);
        $championship = $this->championship();
        $championship->update(['title' => 'Winter Cup']);
        $championship->enrollmentOptions()->update(['active' => false]);
        EnrollmentOption::factory()->for($championship)->create(['licence_categories' => [DriverLicence::LOCAL_NATIONAL->value]]);
        $user = User::factory()->create();
        $previous = Licence::factory()->for($user)->create(['validity_year' => 2026, 'licence_type' => 'int-e', 'race_licence_category' => DriverLicence::LOCAL_INTERNATIONAL]);

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertViewHas('unavailableCategories', fn (Collection $categories): bool => ! $categories->has(DriverLicence::LOCAL_NATIONAL->value)
                && $categories[DriverLicence::LOCAL_INTERNATIONAL->value] === [
                    'message' => 'The option is for this licence type: National. You selected a driver with: International.',
                    'contactUrl' => 'mailto:organizer@example.com?subject=Enrollment%20in%20Winter%20Cup%20with%20licence%20type%20International',
                ])
            ->assertSee('Contact the organizer');

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:'.$previous->ulid])
            ->assertSessionHasErrors(['option' => 'No enrollment option is available for this licence.']);

        $this->assertDatabaseCount('licence_requests', 0);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_a_driver_linked_from_last_years_races_is_renewed_from_the_race_registration(): void
    {
        config(['licences.enabled_types' => ['asi.lkm']]);
        $championship = $this->championship();
        $user = User::factory()->create();
        $participation = Participant::factory()
            ->for(Championship::factory()->create(['title' => 'BKQ 2026', 'start_at' => '2026-03-01', 'licences' => new LicenceSettingsData(provider: LicenceProvider::Asi)]))
            ->driver([
                'first_name' => 'Mario',
                'last_name' => 'Rossi',
                'licence_number' => 'ASI-123',
                'licence_type' => DriverLicence::LOCAL_NATIONAL,
                'sex' => Sex::UNSPECIFIED,
                'birth_date' => '2004-05-14',
                'birth_place' => 'Bergamo',
                'fiscal_code' => null,
                'email' => 'mario@example.com',
                'phone' => '+39 333 1234567',
                'nationality' => 'Italy',
                'residence_address' => ['address' => 'Via Roma 1', 'city' => 'Bergamo', 'province' => 'BG', 'postal_code' => '24121'],
            ])
            ->create(['claimed_by' => $user->getKey(), 'confirmed_at' => now()->subMonths(6)]);
        $subject = 'renew:race-'.$participation->uuid;

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertSee('value="'.$subject.'"', false)
            ->assertSee('raced BKQ 2026');

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => $subject])
            ->assertSessionHasNoErrors();

        $licenceRequest = LicenceRequest::query()->sole();

        $this->assertTrue($championship->enrollments()->sole()->licenceRequest->is($licenceRequest));
        $this->assertSame(2027, $licenceRequest->validity_year);
        $this->assertSame(LicenceProvider::Asi, $licenceRequest->provider);
        $this->assertSame('lkm', $licenceRequest->licence_type);
        $this->assertSame('ASI-123', $licenceRequest->previous_licence_number);
        $this->assertSame('Mario Rossi', $licenceRequest->holder->fullName());

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertDontSee('value="'.$subject.'"', false);
    }

    public function test_the_licence_is_requested_on_the_page_of_the_enrollment_with_the_payment(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->withAllDocuments()->for($user)->create(['validity_year' => 2027]);
        $enrollment = Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create(['amount' => 20000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment]);

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSee('2 things left for you')
            ->assertSeeInOrder(['Pay €200.00', 'Licence', 'Holder', 'To do', 'Documents', 'Forms to sign']);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest, 'enrollment' => $enrollment])
            ->call('open', 'holder')
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertDispatched('checklist-updated', left: '1 thing left for you');

        $this->assertSame(LicenceRequestStatus::Submitted, $licenceRequest->fresh()->status);

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSeeInOrder(['1 thing left for you', 'Pay €200.00', 'Holder', 'Being checked'])
            ->assertDontSee('Draft');
    }

    public function test_the_verified_licence_is_paid_on_the_page_of_the_enrollment(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->verified()->awaitingPayment(5000)->for($user)->create(['validity_year' => 2027]);
        $enrollment = Enrollment::factory()->for($this->championship())->waitingFor($licenceRequest)->create();

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSee('Pay €50.00 for the licence')
            ->assertSee(route('licence-requests.payment.store', $licenceRequest));
    }

    public function test_after_a_rejected_request_the_driver_picks_another_licence_keeping_the_payment(): void
    {
        Notification::fake();
        $championship = $this->championship();
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->submitted()->create(['validity_year' => 2027]);
        $enrollment = Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create(['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::Paid]);
        $declared = Licence::factory()->for($user)->create(['validity_year' => 2027]);

        app(RejectLicenceRequest::class)($licenceRequest, User::factory()->organizer()->create(), 'Documents missing.');

        $this->assertSame(EnrollmentStatus::Submitted, $enrollment->fresh()->status);

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSee('The licence request was rejected: choose another licence.')
            ->assertSee('value="licence:'.$declared->ulid.'"', false);

        $this->actingAs($user)
            ->put(route('my-enrollments.licence.update', $enrollment), ['subject' => 'licence:'.$declared->ulid])
            ->assertRedirect(route('my-enrollments.show', $enrollment));

        $enrollment = $enrollment->fresh();

        $this->assertTrue($enrollment->licence->is($declared));
        $this->assertNull($enrollment->licence_request_id);
        $this->assertSame(EnrollmentPaymentStatus::Paid, $enrollment->payment_status);
        $this->assertSame(9000, $enrollment->amount);
    }

    private function championship(): Championship
    {
        return Championship::factory()->openForEnrollment()->create([
            'start_at' => now()->setDate(2027, 3, 1)->startOfDay(),
            'end_at' => now()->setDate(2027, 10, 31)->startOfDay(),
        ]);
    }
}
