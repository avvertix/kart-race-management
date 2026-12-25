<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\LicenceRequests\EmitLicence;
use App\Actions\LicenceRequests\FlagLicenceRequestSection;
use App\Actions\LicenceRequests\RejectLicenceRequest;
use App\Actions\LicenceRequests\SaveLicenceRequestDetails;
use App\Actions\LicenceRequests\VerifyLicenceRequest;
use App\Data\HolderData;
use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestSection;
use App\Enums\NotificationType;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use App\Notifications\LicenceEmitted;
use App\Notifications\LicenceRequestChangesRequested;
use App\Notifications\LicenceRequestReceived;
use App\Notifications\LicenceRequestRejected;
use App\Notifications\LicenceRequestSubmitted;
use App\Notifications\LicenceRequestVerified;
use Database\Factories\LicenceFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class LicenceNotificationsTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    private const FISCAL_CODE = 'RSSMRA08E14A794X';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('licence-documents');
        Storage::fake('payments');
        Notification::fake();
    }

    public function test_the_applicant_is_told_once_nothing_is_missing(): void
    {
        $licenceRequest = $this->started();

        $this->saveHolder($licenceRequest);
        $this->saveHolder($licenceRequest);

        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestReceived::class, 1);

        $incomplete = LicenceRequest::factory()->withLicenceAndHolder()->create();
        $this->saveHolder($incomplete);

        Notification::assertNotSentTo($incomplete->user, LicenceRequestReceived::class);

        $this->assertSafeMail(new LicenceRequestReceived($licenceRequest->fresh()), $licenceRequest->user, ['We have everything', 'The organizer checks it and tells you if anything needs to be fixed.']);
    }

    public function test_the_organizers_get_one_notification_a_day_with_every_request_to_check(): void
    {
        $organizer = User::factory()->organizer()->create();
        $admin = User::factory()->admin()->create();
        $adminWhoOptedIn = User::factory()->admin()->create(['notification_preferences' => [NotificationType::LicenceRequestSubmitted->value => true]]);
        $driver = User::factory()->create();
        $first = LicenceRequest::factory()->submitted()->create(['holder' => $this->holder(), 'submitted_at' => now()->subHour()]);
        $second = LicenceRequest::factory()->submitted()->create();
        LicenceRequestDocument::factory()->for($first)->count(1)->create();
        LicenceRequest::factory()->withLicenceAndHolder()->withAllDocuments()->create();
        LicenceRequest::factory()->submitted()->withDetailsViewed()->create();

        $this->notifyOrganizers();
        $this->notifyOrganizers();

        foreach ([$organizer, $adminWhoOptedIn] as $user) {
            Notification::assertSentToTimes($user, LicenceRequestSubmitted::class, 1);
        }

        Notification::assertSentTo($organizer, LicenceRequestSubmitted::class, fn (LicenceRequestSubmitted $notification): bool => $notification->licenceRequests === [$first->ulid, $second->ulid]);
        Notification::assertNotSentTo([$admin, $driver, $first->user], LicenceRequestSubmitted::class);

        $this->assertSafeMail(new LicenceRequestSubmitted([$first->ulid, $second->ulid]), $organizer, ['Giulia Bianchi', 'Details, Identity document']);

        $this->travel(1)->day();
        LicenceRequestDocument::factory()->for($second)->create();
        $this->notifyOrganizers();

        Notification::assertSentTo($organizer, LicenceRequestSubmitted::class, fn (LicenceRequestSubmitted $notification): bool => $notification->licenceRequests === [$second->ulid]);
    }

    public function test_the_comments_are_emailed_together_after_30_quiet_minutes(): void
    {
        $organizer = User::factory()->organizer()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->withAllDocuments()->create();

        app(FlagLicenceRequestSection::class)($licenceRequest, $organizer, LicenceRequestSection::Holder, 'The birth place is wrong.');
        $this->travel(20)->minutes();
        app(FlagLicenceRequestSection::class)($licenceRequest, $organizer, LicenceRequestSection::Licence, 'The type is wrong.');
        $this->travel(20)->minutes();
        $this->sendComments();

        Notification::assertNotSentTo($licenceRequest->user, LicenceRequestChangesRequested::class);

        $this->travel(10)->minutes();
        $this->sendComments();
        $this->travel(1)->hour();
        $this->sendComments();

        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestChangesRequested::class, 1);

        $this->assertSafeMail(new LicenceRequestChangesRequested($licenceRequest->fresh()), $licenceRequest->user, [
            'asks you to make changes',
            'The birth place is wrong.',
            'The type is wrong.',
        ]);
    }

    public function test_comments_fixed_before_the_email_are_not_sent(): void
    {
        $licenceRequest = LicenceRequest::factory()->submitted()->create();
        app(FlagLicenceRequestSection::class)($licenceRequest, User::factory()->organizer()->create(), LicenceRequestSection::Holder, 'The birth place is wrong.');
        $this->saveHolder($licenceRequest);

        $this->travel(1)->hour();
        $this->sendComments();

        Notification::assertNotSentTo($licenceRequest->user, LicenceRequestChangesRequested::class);
    }

    public function test_verifying_asks_the_applicant_to_pay(): void
    {
        config(['races.organizer.bank_account' => 'IT60X0542811101000000123456']);

        $organizer = User::factory()->organizer()->create();
        $licenceRequest = $this->underReview();

        app(VerifyLicenceRequest::class)($licenceRequest, $organizer, 4500);

        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestVerified::class, 1);

        $licenceRequest->refresh();

        $this->assertSafeMail(new LicenceRequestVerified($licenceRequest), $licenceRequest->user, [
            $licenceRequest->amountLabel(),
            'IT60X0542811101000000123456',
            $licenceRequest->ulid,
            'You can also pay by cash or credit card at the organizer\'s office.',
        ]);
    }

    public function test_a_request_covered_by_an_enrollment_has_nothing_to_pay(): void
    {
        $organizer = User::factory()->organizer()->create();
        $licenceRequest = $this->underReview();
        $licenceRequest->coverWith(Enrollment::factory()->for(Championship::factory()->openForEnrollment(coversRenewal: true))->waitingFor($licenceRequest)->create());

        app(VerifyLicenceRequest::class)($licenceRequest, $organizer, null);

        $this->assertSafeMail(new LicenceRequestVerified($licenceRequest->fresh()), $licenceRequest->user, ['covered by your enrollment']);
    }

    public function test_rejecting_tells_the_applicant_why(): void
    {
        $organizer = User::factory()->organizer()->create();
        $licenceRequest = LicenceRequest::factory()->submitted()->create();

        app(RejectLicenceRequest::class)($licenceRequest, $organizer, 'The holder already has a licence for this year.');

        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestRejected::class, 1);

        $this->assertSafeMail(new LicenceRequestRejected($licenceRequest->fresh()), $licenceRequest->user, ['The holder already has a licence for this year.']);
    }

    public function test_emitting_links_the_applicant_to_the_licence(): void
    {
        $organizer = User::factory()->organizer()->create();
        $licenceRequest = LicenceRequest::factory()->verified()->create(['payment_status' => LicenceRequestPaymentStatus::Paid]);

        $licence = app(EmitLicence::class)($licenceRequest, $organizer, 'A123456', 2027, UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf'));

        Notification::assertSentToTimes($licenceRequest->user, LicenceEmitted::class, 1);

        $this->assertSafeMail(new LicenceEmitted($licence), $licenceRequest->user, [(string) $licence->validity_year]);
    }

    public function test_turning_off_the_email_keeps_the_notification_in_the_app(): void
    {
        $organizer = User::factory()->organizer()->create(['notification_preferences' => [NotificationType::LicenceRequestSubmitted->value => false]]);
        $adminWhoOptedIn = User::factory()->admin()->create(['notification_preferences' => [NotificationType::LicenceRequestSubmitted->value => true]]);
        $licenceRequest = $this->started();
        $licenceRequest->user->update(['notification_preferences' => [NotificationType::LicenceRequestReceived->value => false]]);

        $this->saveHolder($licenceRequest);
        $this->notifyOrganizers();

        Notification::assertSentTo($licenceRequest->user, LicenceRequestReceived::class, fn ($notification, array $channels) => array_values($channels) === ['database']);
        Notification::assertSentTo($organizer, LicenceRequestSubmitted::class, fn ($notification, array $channels) => array_values($channels) === ['database']);
        Notification::assertSentTo($adminWhoOptedIn, LicenceRequestSubmitted::class, fn ($notification, array $channels) => array_values($channels) === ['mail', 'database']);
    }

    public function test_notifications_are_in_the_language_of_the_user(): void
    {
        $licenceRequest = $this->started();
        $licenceRequest->user->update(['locale' => 'it']);

        $this->saveHolder($licenceRequest);

        Notification::assertSentTo($licenceRequest->user, LicenceRequestReceived::class, fn ($notification, $channels, $notifiable, ?string $locale) => $locale === 'it');
    }

    public function test_the_language_in_use_is_remembered_for_the_notifications(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('language.change', ['lang' => 'it']));
        $this->actingAs($user)->get(route('dashboard'));

        $this->assertEquals('it', $user->fresh()->locale);
    }

    public function test_the_app_copy_links_to_the_request(): void
    {
        $licenceRequest = $this->started();

        $this->saveHolder($licenceRequest);

        Notification::assertSentTo(
            $licenceRequest->user,
            LicenceRequestReceived::class,
            fn (LicenceRequestReceived $notification, array $channels, User $notifiable) => $notification->toArray($notifiable) === ['licence_request' => $licenceRequest->ulid],
        );
    }

    /**
     * Render the mail and check it shows the given texts, links through the notification kept in the app and shows
     * no personal document or fiscal code.
     *
     * @param  array<int, string>  $expected
     */
    private function assertSafeMail(BaseNotification $notification, User $notifiable, array $expected): void
    {
        $notification->id = (string) Str::uuid();

        /** @var MailMessage $mail */
        $mail = $notification->toMail($notifiable);
        $html = html_entity_decode((string) $mail->render(), ENT_QUOTES);

        $this->assertStringStartsWith(route('notifications.open', $notification->id), (string) $mail->actionUrl);
        $this->assertEmpty($mail->attachments);
        $this->assertEmpty($mail->rawAttachments);
        $this->assertStringNotContainsString(self::FISCAL_CODE, $html);
        $this->assertStringContainsString('Manage your email notifications', $html);
        $this->assertStringContainsString(route('notifications.edit'), $html);

        foreach ($expected as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    private function saveHolder(LicenceRequest $licenceRequest): void
    {
        app(SaveLicenceRequestDetails::class)($licenceRequest, LicenceRequestSection::Holder, ['holder' => $licenceRequest->holder]);
    }

    private function notifyOrganizers(): void
    {
        $this->artisan('licence-requests:notify-organizers')->assertSuccessful();
    }

    private function sendComments(): void
    {
        $this->artisan('licence-requests:send-comments')->assertSuccessful();
    }

    /**
     * Everything filled in and uploaded, with the holder still to save.
     */
    private function started(): LicenceRequest
    {
        return LicenceRequest::factory()->withLicenceAndHolder($this->holder())->withAllDocuments()->create();
    }

    /**
     * A submitted request with every document viewed, ready to be verified.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function underReview(array $attributes = []): LicenceRequest
    {
        $licenceRequest = LicenceRequest::factory()->submitted()->withDetailsViewed()->withLicenceAndHolder($this->holder())->withAllDocuments()->create($attributes);

        $licenceRequest->documents()->update(['status' => LicenceRequestDocumentStatus::Accepted]);

        return $licenceRequest->fresh();
    }

    private function holder(): HolderData
    {
        $holder = LicenceFactory::holder('Giulia', 'Bianchi');
        $holder->fiscal_code = self::FISCAL_CODE;

        return $holder;
    }
}
