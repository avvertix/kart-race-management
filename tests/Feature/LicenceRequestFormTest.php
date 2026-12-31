<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\LicenceRequests\FlagLicenceRequestSection;
use App\Enums\LicenceDocument;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestSection;
use App\Enums\LicenceRequestStatus;
use App\Livewire\LicenceRequestForm;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestChangeRequest;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestView;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use ReflectionClass;
use ReflectionMethod;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class LicenceRequestFormTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('licence-documents');
        Storage::fake('payments');
    }

    public function test_other_users_cannot_open_the_request(): void
    {
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->create();
        $document = LicenceRequestDocument::factory()->for($licenceRequest)->create();

        $other = User::factory()->create();

        $this->actingAs($other)->get(route('licence-requests.show', $licenceRequest))->assertForbidden();
        $this->actingAs($other)->get(route('licence-requests.edit', $licenceRequest))->assertForbidden();
        $this->actingAs($other)->get(route('licence-requests.documents.show', [$licenceRequest, $document]))->assertForbidden();
        $this->actingAs($other)->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Privacy]))->assertForbidden();
        $this->actingAs($other)->delete(route('licence-requests.destroy', $licenceRequest))->assertForbidden();
        $this->actingAs($other)
            ->post(route('licence-requests.payment.store', $licenceRequest), ['proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')])
            ->assertForbidden();

        $this->assertModelExists($licenceRequest);
    }

    public function test_each_section_saves_on_its_own_and_reloads(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        $this->actingAs($user)->get(route('licence-requests.edit', $licenceRequest))->assertRedirect(route('licence-requests.show', $licenceRequest));
        $this->actingAs($user)->get(route('licence-requests.show', $licenceRequest))->assertSuccessful()->assertSeeLivewire(LicenceRequestForm::class);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->assertSet('openSection', 'licence')
            ->set('hadLicence', 'yes')
            ->set('provider', 'aci')
            ->set('licenceType', 'int-e')
            ->set('previousLicenceNumber', 'A123456')
            ->call('saveLicence')
            ->assertHasNoErrors()
            ->assertSet('openSection', 'holder');

        $licenceRequest->refresh();

        $this->assertEquals(LicenceProvider::Aci, $licenceRequest->provider);
        $this->assertEquals('int-e', $licenceRequest->licence_type);
        $this->assertTrue($licenceRequest->includes_competitor);
        $this->assertEquals('A123456', $licenceRequest->previous_licence_number);
        $this->assertNull($licenceRequest->holder);
        $this->assertEquals(LicenceRequestStatus::Draft, $licenceRequest->status);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->assertSet('openSection', 'holder')
            ->assertSet('licenceType', 'int-e')
            ->assertSee('By saving, you declare that these details and the documents you upload are true and belong to the driver.')
            ->set('holder', $this->holderInput())
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertSee('The organizer can now see this request')
            ->assertDispatched('checklist-updated', driver: 'Giulia Bianchi')
            ->assertDontSee(LicenceRequestSection::Parents->label());

        $licenceRequest->refresh();

        $this->assertEquals('Giulia Bianchi', $licenceRequest->holder->fullName());
        $this->assertEquals(LicenceRequestStatus::Submitted, $licenceRequest->status);
        $this->assertNotNull($licenceRequest->submitted_at);
    }

    public function test_licence_type_must_belong_to_the_provider(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('hadLicence', 'yes')
            ->set('provider', 'asi')
            ->set('licenceType', 'naz-e')
            ->set('previousLicenceNumber', '')
            ->call('saveLicence')
            ->assertHasErrors(['licenceType', 'previousLicenceNumber']);

        $this->assertNull($licenceRequest->fresh()->licence_type);
    }

    public function test_competitor_licence_is_dropped_for_types_that_cannot_include_it(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('hadLicence', 'yes')
            ->set('provider', 'asi')
            ->set('licenceType', 'ma')
            ->set('previousLicenceNumber', 'ASI-1')
            ->call('saveLicence')
            ->assertHasNoErrors();

        $this->assertFalse($licenceRequest->fresh()->includes_competitor);
    }

    public function test_aci_driver_licence_for_the_driver_only_excludes_the_competitor_licence(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('hadLicence', 'yes')
            ->set('provider', 'aci')
            ->set('licenceType', 'naz-e')
            ->set('driverOnly', true)
            ->set('previousLicenceNumber', 'A123456')
            ->call('saveLicence')
            ->assertHasNoErrors();

        $this->assertFalse($licenceRequest->fresh()->includes_competitor);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest->fresh()])
            ->assertSet('driverOnly', true);
    }

    public function test_invalid_section_is_not_saved(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('holder', [...$this->holderInput(), 'email' => 'not-an-email'])
            ->call('saveHolder')
            ->assertHasErrors('holder.email');

        $this->assertNull($licenceRequest->fresh()->holder);
    }

    public function test_underage_holder_needs_a_parent(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        $component = Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('holder', $this->holderInput(now()->subYears(12)->toDateString()))
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertSee(LicenceRequestSection::Parents->label())
            ->call('saveParents')
            ->assertHasErrors('parents');

        $component
            ->call('addParent')
            ->set('parents.0', [...$this->holderInput(), 'first_name' => 'Marco'])
            ->call('saveParents')
            ->assertHasNoErrors();

        $this->assertEquals(['Marco Bianchi'], array_map(fn ($parent) => $parent->fullName(), $licenceRequest->fresh()->parentHolders()));
    }

    public function test_a_parent_can_have_a_licence_number(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->underage()->for($user)->create(['parents' => []]);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('open', LicenceRequestSection::Parents->value)
            ->call('addParent')
            ->call('addParent')
            ->set('parents.0', [...$this->holderInput(), 'licence_number' => str_repeat('1', 251)])
            ->set('parents.1', [...$this->holderInput(), 'licence_number' => ''])
            ->call('saveParents')
            ->assertHasErrors(['parents.0.licence_number' => 'max'])
            ->set('parents.0.licence_number', ' PARENT-123 ')
            ->call('saveParents')
            ->assertHasNoErrors();

        $this->assertSame(['PARENT-123', null], array_map(fn ($parent) => $parent->licence_number, $licenceRequest->fresh()->parentHolders()));

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest->fresh()])
            ->assertSet('parents.0.licence_number', 'PARENT-123');
    }

    public function test_documents_are_uploaded_from_the_form(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('open', 'documents')
            ->assertSee('Medical certificate')
            ->set('files.medical_certificate', UploadedFile::fake()->create('certificate.pdf', 50, 'application/pdf'))
            ->assertHasNoErrors()
            ->assertSee('certificate.pdf');

        $upload = $licenceRequest->documents()->sole();

        $this->assertEquals(LicenceDocument::MedicalCertificate, $upload->document);
        Storage::disk('licence-documents')->assertExists($upload->path);

        $this->actingAs($user)->get(route('licence-requests.documents.show', [$licenceRequest, $upload]))->assertSuccessful();
    }

    public function test_actions_do_not_shadow_livewire_client_methods(): void
    {
        $reserved = ['upload', 'uploadMultiple', 'removeUpload', 'cancelUpload', 'set', 'get', 'call', 'watch', 'entangle', 'refresh', 'commit', 'dispatch', 'on'];

        $actions = collect((new ReflectionClass(LicenceRequestForm::class))->getMethods(ReflectionMethod::IS_PUBLIC))
            ->filter(fn (ReflectionMethod $method) => $method->class === LicenceRequestForm::class)
            ->map(fn (ReflectionMethod $method) => $method->getName())
            ->all();

        $this->assertEmpty(array_intersect($reserved, $actions), 'wire:click on these names calls the Livewire client method instead of the action.');
    }

    public function test_the_payment_comes_after_the_organizer_checked_everything(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->withAllDocuments()->for($user)->create();

        $this->actingAs($user)
            ->get(route('licence-requests.show', $licenceRequest))
            ->assertSee('Nothing left for you to do.')
            ->assertSee('You pay the licence once the organizer has checked everything and set the amount.')
            ->assertDontSee(route('licence-requests.payment.store', $licenceRequest));
    }

    public function test_proof_is_uploaded_from_the_request_page_once_verified(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->verified()->awaitingPayment(5000)->for($user)->create();

        $this->actingAs($user)
            ->get(route('licence-requests.show', $licenceRequest))
            ->assertSuccessful()
            ->assertSee('Your request is verified')
            ->assertSee('Pay €50.00 so the organizer can request your licence.')
            ->assertSee(route('licence-requests.payment.store', $licenceRequest));

        $this->actingAs($user)
            ->post(route('licence-requests.payment.store', $licenceRequest), ['proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')])
            ->assertRedirect(route('licence-requests.show', $licenceRequest))
            ->assertSessionHasNoErrors();

        $this->assertEquals(LicenceRequestPaymentStatus::PaymentSubmitted, $licenceRequest->fresh()->payment_status);
        $this->assertEquals(1, $licenceRequest->payments()->count());
    }

    public function test_a_holder_copied_from_another_licence_counts_once_the_driver_saves_it(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->withAllDocuments()->for($user)->create();

        $this->assertEquals([LicenceRequestSection::Holder], $licenceRequest->missingSections());

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->assertSet('openSection', 'holder')
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertSet('openSection', '');

        $licenceRequest->refresh();

        $this->assertEquals(LicenceRequestStatus::Submitted, $licenceRequest->status);
        $this->assertNotNull($licenceRequest->completed_at);
        $this->assertEquals(LicenceRequestPaymentStatus::AwaitingPrice, $licenceRequest->payment_status);
    }

    public function test_nothing_changes_once_the_organizer_verified_the_request(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->withAllDocuments()->for($user)->create();
        $form = Livewire::actingAs($user)->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest]);
        $licenceRequest->update(['status' => LicenceRequestStatus::Verified]);

        $form->set('holder.birth_place', 'Brescia')->call('saveHolder')->assertForbidden();

        $this->assertNotEquals('Brescia', $licenceRequest->fresh()->holder->birth_place);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest->fresh()])
            ->call('open', 'holder')
            ->assertSee('Checked by the organizer: ask them for any change.')
            ->assertDontSee('Save and continue');
    }

    public function test_the_driver_sees_a_comment_straight_away_and_fixes_it_by_saving_the_section(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->withDetailsViewed()->withAllDocuments()->for($user)->create();
        app(FlagLicenceRequestSection::class)($licenceRequest, User::factory()->organizer()->create(), LicenceRequestSection::Holder, 'Birth place is wrong.');

        $this->actingAs($user)
            ->get(route('licence-requests.show', $licenceRequest))
            ->assertSee('1 thing left for you')
            ->assertSeeInOrder(['Holder', 'To fix', 'Birth place is wrong.']);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest->fresh()])
            ->assertSet('openSection', 'holder')
            ->set('holder.birth_place', 'Brescia')
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertDontSee('Birth place is wrong.')
            ->assertDispatched('checklist-updated', left: 'Nothing left for you to do.');

        $licenceRequest->refresh();

        $this->assertEquals('Brescia', $licenceRequest->holder->birth_place);
        $this->assertTrue($licenceRequest->hasResolvedAllChanges());
        $this->assertTrue($licenceRequest->hasDetailsToCheck());
        $this->assertEquals(['holder'], $licenceRequest->changed_sections);
    }

    public function test_details_already_viewed_go_back_to_the_organizer_only_when_they_change(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->withDetailsViewed()->for($user)->create();

        Livewire::actingAs($user)->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])->call('saveHolder')->assertHasNoErrors();

        $this->assertNotNull($licenceRequest->fresh()->details_viewed_at);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('holder.phone', '+39 333 0000000')
            ->call('saveHolder')
            ->assertHasNoErrors();

        $this->assertNull($licenceRequest->fresh()->details_viewed_at);
        $this->assertEquals(['holder'], $licenceRequest->fresh()->changed_sections);
    }

    public function test_moving_on_does_not_resolve_a_change_request_but_uploading_does(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->for($user)->create();
        $changeRequest = LicenceRequestChangeRequest::factory()->for($licenceRequest)->create(['section' => LicenceRequestSection::Documents, 'note' => 'Add the medical certificate.']);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('continue', 'documents');

        $this->assertNull($changeRequest->fresh()->resolved_at);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('continue', 'holder')
            ->assertNotFound();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('files.medical_certificate', UploadedFile::fake()->create('certificate.pdf', 50, 'application/pdf'))
            ->assertHasNoErrors();

        $this->assertNotNull($changeRequest->fresh()->resolved_at);
    }

    public function test_fixing_the_holder_into_an_underage_one_opens_the_parents(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->for($user)->create();
        LicenceRequestChangeRequest::factory()->for($licenceRequest)->create(['section' => LicenceRequestSection::Holder, 'note' => 'Wrong birth date.']);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->set('holder.birth_date', now()->subYears(12)->toDateString())
            ->call('saveHolder')
            ->assertHasNoErrors()
            ->assertSet('openSection', 'parents')
            ->call('addParent')
            ->set('parents.0', [...$this->holderInput(), 'first_name' => 'Marco'])
            ->call('saveParents')
            ->assertHasNoErrors()
            ->assertSet('openSection', 'documents');
    }

    public function test_removing_the_second_parent_removes_their_documents(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->underage()->for($user)->create();

        $component = Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('addParent')
            ->set('parents.1', [...$this->holderInput(), 'first_name' => 'Anna'])
            ->call('saveParents')
            ->assertHasNoErrors()
            ->set('files.identity_document-1', UploadedFile::fake()->create('anna.pdf', 50, 'application/pdf'))
            ->assertHasNoErrors();

        $upload = $licenceRequest->documents()->sole();

        $component
            ->call('removeParent', 1)
            ->call('saveParents')
            ->assertHasNoErrors();

        $this->assertModelMissing($upload);
        Storage::disk('licence-documents')->assertMissing($upload->path);
    }

    public function test_pre_filled_form_downloads_as_pdf(): void
    {
        config(['licences.forms' => []]);

        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->for($user)->create();

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Privacy]))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::ParentalAuthorisation]))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::MedicalCertificate]))
            ->assertNotFound();
    }

    public function test_parental_authorisation_is_pre_filled_with_holder_parents_and_organizer(): void
    {
        config([
            'licences.forms' => [],
            'races.organizer' => ['name' => 'Kart Club Example', 'address' => 'Via Roma 1, Milano', 'vat' => '01234567890'],
        ]);

        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->underage()->for($user)->create();
        $parent = $licenceRequest->parentHolders()[0];

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::ParentalAuthorisation]))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->view('licence-forms.parental-authorisation', [
            'document' => LicenceDocument::ParentalAuthorisation,
            'licenceRequest' => $licenceRequest,
            'holder' => $licenceRequest->holder,
            'parents' => $licenceRequest->parentHolders(),
        ])
            ->assertSee('Kart Club Example')
            ->assertSee('Via Roma 1, Milano')
            ->assertSee('P.IVA 01234567890')
            ->assertDontSee('ACI')
            ->assertSee('Luca Rossi')
            ->assertSee('Mario Rossi')
            ->assertSee($parent->phone)
            ->assertSee($licenceRequest->holder?->residence_address->city ?? '');
    }

    public function test_delegation_is_pre_filled_for_an_adult_holder(): void
    {
        config(['licences.delegate' => 'Anna Verdi']);

        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->for($user)->create([
            'previous_licence_number' => '654321',
            'validity_year' => 2027,
        ]);

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('open', LicenceRequestSection::Forms->value)
            ->assertSee(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Delegation]));

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Delegation]))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->delegation($licenceRequest)
            ->assertSee('Mario Rossi')
            ->assertSee('14/05/2008')
            ->assertSee('Via Roma 1, 24121 Bergamo, BG')
            ->assertSee('654321')
            ->assertSee('NAZ E, anno 2027')
            ->assertSee('Anna Verdi')
            ->assertSee('certificato medico sportivo')
            ->assertDontSee('minore');
    }

    public function test_delegation_of_an_underage_holder_is_signed_by_the_parent(): void
    {
        $this->delegation(LicenceRequest::factory()->underage()->create())
            ->assertSeeInOrder(['sottoscritto', 'Mario Rossi', 'sul minore', 'Luca Rossi', 'licenza del minore n.', 'autorizzazione per il rilascio della licenza al minore']);
    }

    public function test_delegation_leaves_out_what_does_not_apply(): void
    {
        $this->delegation(LicenceRequest::factory()->withLicenceAndHolder()->firstLicence()->create(['licence_type' => 'mechanic']))
            ->assertSee('Meccanico')
            ->assertDontSee('titolare di licenza n.')
            ->assertDontSee('certificato medico sportivo');
    }

    public function test_a_parent_identity_document_is_asked_for_before_the_parents_are_entered(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->underage()->for($user)->create(['parents' => []]);

        $component = Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('open', LicenceRequestSection::Documents->value)
            ->assertSee('Parent or guardian 1')
            ->set('files.identity_document-0', UploadedFile::fake()->create('parent.pdf', 50, 'application/pdf'))
            ->assertHasNoErrors();

        $upload = $licenceRequest->documents()->sole();

        $component
            ->call('addParent')
            ->set('parents.0', [...$this->holderInput(), 'first_name' => 'Marco'])
            ->call('saveParents')
            ->assertHasNoErrors()
            ->call('open', LicenceRequestSection::Documents->value)
            ->assertSee('Marco');

        $this->assertModelExists($upload);
    }

    public function test_a_form_published_by_the_provider_is_downloaded_from_its_website(): void
    {
        config(['licences.forms' => ['aci' => ['privacy' => 'https://example.com/aci-privacy.pdf']]]);

        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->for($user)->create();

        Livewire::actingAs($user)
            ->test(LicenceRequestForm::class, ['licenceRequest' => $licenceRequest])
            ->call('open', LicenceRequestSection::Forms->value)
            ->assertSeeHtml('href="https://example.com/aci-privacy.pdf"')
            ->assertSee('Download from ACI Sport')
            ->assertSee('Opens the provider\'s website. Fill it in by hand.')
            ->assertSee('Download pre-filled');

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Privacy]))
            ->assertRedirect('https://example.com/aci-privacy.pdf');

        $this->actingAs($user)
            ->get(route('licence-requests.forms.show', [$licenceRequest, LicenceDocument::Delegation]))
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_requester_deletes_a_request_until_it_was_complete(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->for($user)->create();
        $completed = LicenceRequest::factory()->completed()->for($user)->create();

        $this->actingAs($user)
            ->get(route('my-licences.index'))
            ->assertSee(route('licence-requests.show', $licenceRequest));

        $this->actingAs($user)
            ->delete(route('licence-requests.destroy', $licenceRequest))
            ->assertRedirect(route('my-licences.index'));
        $this->actingAs($user)->delete(route('licence-requests.destroy', $completed))->assertForbidden();

        $this->assertModelMissing($licenceRequest);
        $this->assertModelExists($completed);
    }

    public function test_a_request_without_a_name_shows_when_it_was_started_and_never_says_draft(): void
    {
        $this->travelTo('2026-11-05 10:00');
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->for($user)->create();

        foreach (['my-licences.index' => [], 'licence-requests.show' => [$licenceRequest]] as $route => $parameters) {
            $this->actingAs($user)
                ->get(route($route, $parameters))
                ->assertSuccessful()
                ->assertSee('No driver yet, started on 5 November 2026')
                ->assertDontSee('Draft');
        }
    }

    private function delegation(LicenceRequest $licenceRequest): TestView
    {
        return $this->view('licence-forms.delegation', [
            'document' => LicenceDocument::Delegation,
            'licenceRequest' => $licenceRequest,
            'holder' => $licenceRequest->holder,
            'parents' => $licenceRequest->parentHolders(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function holderInput(string $birthDate = '1990-04-02'): array
    {
        return [
            'first_name' => 'Giulia',
            'last_name' => 'Bianchi',
            'sex' => '20',
            'birth_date' => $birthDate,
            'birth_place' => 'Brescia',
            'fiscal_code' => '',
            'nationality' => 'Italian',
            'email' => 'giulia@example.com',
            'phone' => '+39 333 7654321',
            'residence_address' => [
                'address' => 'Via Milano 3',
                'city' => 'Brescia',
                'province' => 'BS',
                'postal_code' => '25121',
            ],
        ];
    }
}
