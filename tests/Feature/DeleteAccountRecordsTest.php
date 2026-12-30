<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\DeleteUser;
use App\Actions\Enrollments\ConfirmEnrollment;
use App\Actions\Enrollments\RejectEnrollment;
use App\Actions\LicenceRequests\RejectLicenceRequest;
use App\Enums\BibReservationStatus;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestStatus;
use App\Livewire\Settings\DeleteUserForm;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Entitlement;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\User;
use App\Support\AccountRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class DeleteAccountRecordsTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('licence-documents');
        Storage::fake('payments');
    }

    public function test_without_payments_or_issued_licences_what_is_open_is_closed(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->enrollment($user);
        $reservation = BibReservation::factory()->for($enrollment->championship)->create(['enrollment_id' => $enrollment->getKey(), 'status' => BibReservationStatus::Pending]);
        $unfinished = LicenceRequest::factory()->submitted()->withAllDocuments()->for($user)->create();
        $complete = LicenceRequest::factory()->verified()->awaitingPayment()->withAllDocuments()->for($user)->create();
        $waiting = Enrollment::factory()->waitingFor($unfinished)->create();

        app(DeleteUser::class)($user);

        $this->assertModelMissing($user);
        $this->assertSame(EnrollmentStatus::Withdrawn, $enrollment->fresh()->status);
        $this->assertSame(BibReservationStatus::Released, $reservation->fresh()->status);
        $this->assertSame(EnrollmentStatus::Withdrawn, $waiting->fresh()->status);
        $this->assertNull($waiting->fresh()->licence_request_id);
        $this->assertModelMissing($unfinished);
        $this->assertSame(LicenceRequestStatus::Rejected, $complete->fresh()->status);
        $this->assertDatabaseCount('licence_request_documents', 0);
        $this->assertDatabaseCount('licences', 0);
        Notification::assertNothingSent();
    }

    public function test_a_payment_proof_waiting_for_review_blocks_the_deletion(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->enrollment($user, 18000);
        Payment::factory()->proofFor($enrollment)->create();
        $enrollment->refreshPaymentStatus();
        $open = $this->enrollment($user);

        Livewire::actingAs($user)
            ->test(DeleteUserForm::class)
            ->assertSee($enrollment->championship->title)
            ->set('password', 'password')
            ->set('acknowledged', true)
            ->call('deleteUser')
            ->assertHasErrors('account');

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
        $this->assertSame(EnrollmentStatus::Submitted, $open->fresh()->status);
    }

    public function test_a_licence_request_proof_blocks_only_while_the_organizer_can_review_it(): void
    {
        $user = User::factory()->create();
        $licenceRequest = LicenceRequest::factory()->verified()->for($user)->create(['payment_status' => LicenceRequestPaymentStatus::PaymentSubmitted, 'amount' => 5000]);

        $this->assertCount(1, AccountRecords::of($user->getKey())->underReview());

        app(RejectLicenceRequest::class)($licenceRequest, User::factory()->organizer()->create(), 'Not eligible.');

        $records = AccountRecords::of($user->getKey());

        $this->assertCount(0, $records->underReview());
        $this->assertNotNull($records->fingerprint());
    }

    public function test_a_deposit_or_full_payment_needs_the_warning_to_be_accepted_and_the_enrollment_stays_submitted(): void
    {
        $user = User::factory()->create();
        $depositPaid = $this->enrollment($user, 95000, ['deposit_amount' => 30000]);
        $paid = $this->enrollment($user, 18000);
        $this->pay($depositPaid, 30000);
        $this->pay($paid, 18000);
        $this->assertSame(EnrollmentPaymentStatus::DepositPaid, $depositPaid->payment_status);

        $form = Livewire::actingAs($user)
            ->test(DeleteUserForm::class)
            ->assertSee(['€300.00', '€180.00'])
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors('account');

        $this->assertModelExists($user);

        $form->set('acknowledged', true)->call('deleteUser')->assertHasNoErrors()->assertRedirect('/');

        $this->assertGuest();
        $this->assertModelMissing($user);

        foreach ([$depositPaid, $paid] as $enrollment) {
            $enrollment->refresh();
            $this->assertNull($enrollment->user_id);
            $this->assertSame(EnrollmentStatus::Submitted, $enrollment->status);
            $this->assertNotNull($enrollment->licence);
            $this->assertCount(1, $enrollment->payments);
        }
    }

    public function test_a_payment_received_after_the_warning_is_shown_before_deleting(): void
    {
        $user = User::factory()->create();
        $first = $this->enrollment($user, 18000);
        $second = $this->enrollment($user, 25000);
        $this->pay($first, 18000);

        $form = Livewire::actingAs($user)->test(DeleteUserForm::class)->set('password', 'password')->set('acknowledged', true);

        $this->pay($second, 25000);

        $form->call('deleteUser')->assertHasErrors('account')->assertSet('acknowledged', false)->assertSee('€250.00');
        $this->assertModelExists($user);

        $form->set('acknowledged', true)->call('deleteUser')->assertHasNoErrors();
        $this->assertModelMissing($user);
    }

    public function test_a_confirmed_enrollment_with_nothing_to_pay_stays_after_the_warning(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->enrollment($user, state: ['status' => EnrollmentStatus::Confirmed]);

        $this->deleteAccepting($user);

        $this->assertSame(EnrollmentStatus::Confirmed, $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->user_id);
        $this->assertModelExists($enrollment->licence);
    }

    public function test_an_issued_licence_stays_and_a_declared_one_is_deleted(): void
    {
        $user = User::factory()->create();
        $issued = Licence::factory()->emitted()->for($user)->create();
        $declared = Licence::factory()->verified()->for($user)->create();
        $namedByAnotherAccount = Licence::factory()->verified()->for($user)->create();
        Enrollment::factory()->create(['competitor_licence_id' => $namedByAnotherAccount->getKey()]);

        $this->assertThrows(fn () => app(DeleteUser::class)($user), ValidationException::class);

        $this->deleteAccepting($user);

        $this->assertNull($issued->fresh()->user_id);
        $this->assertModelMissing($declared);
        $this->assertModelExists($namedByAnotherAccount);
    }

    public function test_a_paid_request_and_one_a_paid_enrollment_waits_for_stay_open(): void
    {
        $user = User::factory()->create();
        $paid = LicenceRequest::factory()->verified()->for($user)->create(['payment_status' => LicenceRequestPaymentStatus::Paid, 'amount' => 5000]);
        $awaited = LicenceRequest::factory()->submitted()->for($user)->create();
        $enrollment = Enrollment::factory()->waitingFor($awaited)->create(['amount' => 18000]);
        $this->pay($enrollment, 18000);

        $this->deleteAccepting($user);

        $this->assertSame(LicenceRequestStatus::Verified, $paid->fresh()->status);
        $this->assertSame(LicenceRequestStatus::Submitted, $awaited->fresh()->status);
        $this->assertSame($awaited->getKey(), $enrollment->fresh()->licence_request_id);

        $this->artisan('licence-requests:remind-unfinished')->assertSuccessful();
    }

    public function test_unused_promo_codes_are_in_the_warning(): void
    {
        $user = User::factory()->create();
        $championship = Championship::factory()->create(['end_at' => now()->addMonth()]);
        $unused = PromoCode::factory()->claimed()->for($championship)->create(['claimed_by_user_id' => $user->getKey()]);
        $used = PromoCode::factory()->claimed()->for($championship)->create(['claimed_by_user_id' => $user->getKey()]);
        $credit = PromoCode::factory()->for($championship)->create();
        $this->entitlement($unused, remaining: 1);
        $this->entitlement($used, remaining: 0);
        $this->enrollment($user, state: ['status' => EnrollmentStatus::Withdrawn, 'credited_at' => now(), 'credit_promo_code_id' => $credit->getKey()]);

        Livewire::actingAs($user)
            ->test(DeleteUserForm::class)
            ->assertSee([$unused->code, $credit->code])
            ->assertDontSee($used->code);
    }

    public function test_an_admin_sees_the_same_warning_and_must_accept_it(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $enrollment = $this->enrollment($user, 18000);
        $this->pay($enrollment, 18000);

        $this->actingAs($admin)
            ->get(route('users.edit', $user))
            ->assertSee([$enrollment->championship->title, '€180.00']);

        $this->actingAs($admin)
            ->from(route('users.edit', $user))
            ->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.edit', $user))
            ->assertSessionHasErrors('account');

        $this->assertModelExists($user);

        $this->actingAs($admin)
            ->delete(route('users.destroy', $user), ['acknowledged' => AccountRecords::of($user->getKey())->fingerprint()])
            ->assertRedirect(route('users.index'))
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($user);
    }

    public function test_the_organizer_works_on_records_without_an_owner(): void
    {
        $organizer = User::factory()->organizer()->create();
        $user = User::factory()->create();
        $toReject = $this->enrollment($user, 18000);
        $this->pay($toReject, 18000);
        $toConfirm = $this->enrollment($user, 18000);
        $this->pay($toConfirm, 18000);
        $licence = Licence::factory()->emitted()->for($user)->create();
        $licenceRequest = LicenceRequest::factory()->verified()->for($user)->create(['payment_status' => LicenceRequestPaymentStatus::Paid, 'amount' => 5000]);
        $this->deleteAccepting($user);

        foreach ([
            route('enrollments.show', $toReject),
            route('licences.show', $licence),
            route('licences.index'),
            route('licence-request-reviews.show', $licenceRequest),
        ] as $url) {
            $this->actingAs($organizer)->get($url)->assertOk()->assertSee('Deleted account');
        }

        $this->actingAs($organizer)->get(route('licence-request-reviews.index'))->assertOk();
        $this->actingAs($organizer)->get(route('championships.enrollments.index', $toReject->championship))->assertOk();

        app(RejectEnrollment::class)($toReject->fresh(), 'Not eligible.');
        app(ConfirmEnrollment::class)($toConfirm->fresh(), $organizer);
        app(RejectLicenceRequest::class)($licenceRequest->fresh(), $organizer, 'Not eligible.');

        $this->assertSame(EnrollmentStatus::Rejected, $toReject->fresh()->status);
        $this->assertSame(EnrollmentStatus::Confirmed, $toConfirm->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_the_organizer_is_not_offered_the_requests_of_other_deleted_accounts(): void
    {
        $organizer = User::factory()->organizer()->create();
        $awaited = LicenceRequest::factory()->submitted()->create();
        $enrollment = Enrollment::factory()->waitingFor($awaited)->create();
        $ofAnother = LicenceRequest::factory()->submitted()->create();
        $awaited->update(['user_id' => null]);
        $ofAnother->update(['user_id' => null]);
        $enrollment->update(['user_id' => null]);

        $this->actingAs($organizer)
            ->get(route('enrollments.show', $enrollment))
            ->assertOk()
            ->assertViewHas('licenceRequestCandidates', fn ($candidates): bool => $candidates->isEmpty());
    }

    public function test_unconfirmed_accounts_are_still_pruned_when_records_have_no_owner(): void
    {
        Enrollment::factory()->create(['user_id' => null]);
        $withRecords = User::factory()->unverified()->create(['password' => null]);
        LicenceRequest::factory()->for($withRecords)->create();
        $withoutRecords = User::factory()->unverified()->create(['password' => null]);
        DB::table('users')->whereIn('id', [$withRecords->getKey(), $withoutRecords->getKey()])->update(['awaiting_code_since' => now()->subDays(8)]);

        $this->artisan('users:prune-unconfirmed')->assertSuccessful();

        $this->assertModelExists($withRecords);
        $this->assertModelMissing($withoutRecords);
    }

    /**
     * An Enrollment with a verified Licence, in a championship of its own.
     *
     * @param  array<string, mixed>  $state
     */
    private function enrollment(User $user, int $amount = 0, array $state = []): Enrollment
    {
        $championship = Championship::factory()->openForEnrollment()->create();

        return Enrollment::factory()
            ->for($championship)
            ->for($user)
            ->for(Licence::factory()->verified()->for($user)->create(['validity_year' => $championship->start_at->year]))
            ->create(['amount' => $amount, 'payment_status' => $amount > 0 ? EnrollmentPaymentStatus::AwaitingPayment : EnrollmentPaymentStatus::NotDue, ...$state]);
    }

    private function pay(Enrollment $enrollment, int $amount): void
    {
        Payment::factory()->confirmedFor($enrollment, $amount)->create();
        $enrollment->refreshPaymentStatus();
    }

    private function entitlement(PromoCode $promoCode, int $remaining): void
    {
        Entitlement::factory()->create([
            'championship_id' => $promoCode->championship_id,
            'source_type' => $promoCode->getMorphClass(),
            'source_id' => $promoCode->getKey(),
            'remaining' => $remaining,
        ]);
    }

    private function deleteAccepting(User $user): void
    {
        app(DeleteUser::class)($user, AccountRecords::of($user->getKey())->fingerprint());
    }
}
