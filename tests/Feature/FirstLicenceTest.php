<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\LicenceRequestForm;
use App\Livewire\LicenceRequestReview;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
use App\Notifications\LicenceRequestReceived;
use App\Notifications\LicenceRequestSubmitted;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class FirstLicenceTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-05 10:00');
    }

    public function test_the_licence_section_asks_first_whether_there_was_a_licence_last_year(): void
    {
        $licenceRequest = LicenceRequest::factory()->create(['is_first_licence' => null, 'validity_year' => 2027]);

        $this->form($licenceRequest)
            ->assertSee('Did the driver have a licence in 2026?')
            ->assertDontSee('id="previousLicenceNumber"', false)
            ->set('provider', 'asi')
            ->set('licenceType', 'ma')
            ->call('saveLicence')
            ->assertHasErrors('hadLicence')
            ->set('hadLicence', 'yes')
            ->assertSee('id="previousLicenceNumber"', false)
            ->call('saveLicence')
            ->assertHasErrors('previousLicenceNumber');

        $this->assertNull($licenceRequest->fresh()->is_first_licence);
    }

    public function test_a_first_licence_needs_no_number_and_can_be_of_any_type(): void
    {
        $licenceRequest = LicenceRequest::factory()->create(['is_first_licence' => null, 'validity_year' => 2027]);

        $this->form($licenceRequest)
            ->set('hadLicence', 'yes')
            ->set('previousLicenceNumber', 'A123456')
            ->set('hadLicence', 'no')
            ->set('provider', 'aci')
            ->assertSee('Suggested: national')
            ->set('licenceType', 'int-e')
            ->call('saveLicence')
            ->assertHasNoErrors()
            ->assertSet('openSection', 'holder');

        $licenceRequest->refresh();

        $this->assertTrue($licenceRequest->isFirstLicence());
        $this->assertSame('int-e', $licenceRequest->licence_type);
        $this->assertNull($licenceRequest->previous_licence_number);
        $this->assertNull($licenceRequest->previous_licence_number_hash);
    }

    public function test_the_only_national_type_is_picked_for_a_first_licence(): void
    {
        config(['licences.enabled_types' => ['aci.naz-e', 'aci.int-e']]);

        $this->form(LicenceRequest::factory()->create(['is_first_licence' => null]))
            ->set('provider', 'aci')
            ->assertSet('licenceType', '')
            ->set('hadLicence', 'no')
            ->assertSet('licenceType', 'naz-e');
    }

    public function test_enrolling_a_driver_not_listed_asks_whether_they_had_a_licence(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create(['start_at' => '2027-03-01']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertSee('Did the driver have a licence in 2026?');

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:new'])
            ->assertSessionHasErrors('had_licence');

        $this->assertDatabaseCount('enrollments', 0);

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:new', 'had_licence' => 'no'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($championship->enrollments()->sole()->licenceRequest->isFirstLicence());
    }

    public function test_starting_a_request_again_opens_the_empty_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('licence-requests.store'));
        $licenceRequest = LicenceRequest::query()->sole();

        $this->actingAs($user)
            ->post(route('licence-requests.store'))
            ->assertRedirect(route('licence-requests.show', $licenceRequest));

        $this->assertDatabaseCount('licence_requests', 1);

        $licenceRequest->update(['licence_type' => 'ma']);

        $this->actingAs($user)->post(route('licence-requests.store'));

        $this->assertDatabaseCount('licence_requests', 2);
    }

    public function test_enrolling_takes_the_empty_request_unless_another_enrollment_waits_for_it(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create(['start_at' => '2027-03-01']);
        $user = User::factory()->create();
        $empty = LicenceRequest::factory()->for($user)->create(['is_first_licence' => null, 'provider' => null, 'licence_type' => null, 'holder' => null, 'previous_licence_number' => null, 'validity_year' => 2027]);

        foreach (['no', 'yes'] as $answer) {
            $this->actingAs($user)
                ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:new', 'had_licence' => $answer])
                ->assertSessionHasNoErrors();
        }

        [$first, $second] = $championship->enrollments()->oldest('id')->get();

        $this->assertTrue($first->licenceRequest->is($empty));
        $this->assertTrue($first->licenceRequest->isFirstLicence());
        $this->assertFalse($second->licenceRequest->is($empty));
        $this->assertFalse($second->licenceRequest->isFirstLicence());
    }

    public function test_the_organizer_sees_and_filters_first_licences(): void
    {
        $first = LicenceRequest::factory()->submitted()->firstLicence()->create();
        $renewal = LicenceRequest::factory()->submitted()->create();
        $enrollment = Enrollment::factory()->waitingFor($first)->create();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('licence-request-reviews.index'))
            ->assertSee(route('licence-request-reviews.show', $first))
            ->assertSee(route('licence-request-reviews.show', $renewal));

        $this->actingAs($organizer)
            ->get(route('licence-request-reviews.index', ['first_licence' => 1]))
            ->assertSee(route('licence-request-reviews.show', $first))
            ->assertDontSee(route('licence-request-reviews.show', $renewal));

        $this->actingAs($organizer)->get(route('licence-request-reviews.show', $first))->assertSee('First licence');
        $this->actingAs($organizer)->get(route('licence-request-reviews.show', $renewal))->assertDontSee('First licence');
        $this->actingAs($organizer)->get(route('enrollments.show', $enrollment))->assertSee('First licence');
        $this->actingAs($organizer)->get(route('enrollments.index'))->assertSee('First licence');
    }

    public function test_the_emails_say_it_is_a_first_licence(): void
    {
        $first = LicenceRequest::factory()->submitted()->firstLicence()->create();
        $renewal = LicenceRequest::factory()->submitted()->create();
        $user = User::factory()->create();

        foreach ([[$first, true], [$renewal, false]] as [$licenceRequest, $isFirst]) {
            $toOrganizer = new LicenceRequestSubmitted([$licenceRequest->ulid]);
            $toApplicant = new LicenceRequestReceived($licenceRequest);
            $toOrganizer->id = $toApplicant->id = 'test';

            $this->assertSame($isFirst, in_array('For a first licence get in touch with the driver, as extra steps may be needed.', $toOrganizer->toMail($user)->introLines, true));
            $this->assertSame($isFirst, in_array('The organizer will get in touch with you, as extra steps may be needed.', $toApplicant->toMail($user)->introLines, true));
        }
    }

    public function test_the_number_is_not_suggested_when_emitting_a_first_licence(): void
    {
        $licenceRequest = LicenceRequest::factory()->verified()->firstLicence()->create(['provider' => 'aci', 'licence_type' => 'naz-e']);

        Livewire::actingAs(User::factory()->organizer()->create())
            ->test(LicenceRequestReview::class, ['licenceRequest' => $licenceRequest])
            ->assertSet('number', '');
    }

    public function test_drivers_are_no_longer_sent_to_the_organizer_for_a_first_licence(): void
    {
        $user = User::factory()->create();
        Licence::factory()->for($user)->create();

        foreach ([route('my-licences.index'), route('public.licence-renewal')] as $url) {
            $this->actingAs($user)
                ->get($url)
                ->assertOk()
                ->assertSee('first', false)
                ->assertDontSee('write to the organizer');
        }
    }

    private function form(LicenceRequest $licenceRequest): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($licenceRequest->user)->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest]);
    }
}
