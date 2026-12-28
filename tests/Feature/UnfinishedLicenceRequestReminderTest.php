<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\LicenceDocument;
use App\Enums\LicenceRequestSection;
use App\Enums\NotificationType;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use App\Notifications\LicenceRequestUnfinished;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class UnfinishedLicenceRequestReminderTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-05 09:00');
    }

    public function test_an_unsent_request_is_reminded_after_3_and_7_days_once_each(): void
    {
        Notification::fake();
        $licenceRequest = LicenceRequest::factory()->create();

        foreach ([2 => 0, 3 => 1, 4 => 1, 6 => 1, 7 => 2, 8 => 2, 30 => 2] as $day => $reminders) {
            $this->travelTo('2026-11-05 09:00');
            $this->travel($day)->days();
            $this->remind();

            Notification::assertSentToTimes($licenceRequest->user, LicenceRequestUnfinished::class, $reminders);
        }
    }

    public function test_activity_starts_the_count_again(): void
    {
        Notification::fake();
        $licenceRequest = LicenceRequest::factory()->withLicenceAndHolder()->create();
        $this->travel(3)->days();
        $this->remind();

        $this->travel(1)->days();
        LicenceRequestDocument::factory()->for($licenceRequest)->create(['document' => LicenceDocument::IdentityDocument]);

        $this->travel(2)->days();
        $this->remind();
        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestUnfinished::class, 1);

        $this->travel(1)->days();
        $this->remind();
        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestUnfinished::class, 2);
    }

    public function test_a_request_already_left_alone_for_long_gets_one_reminder(): void
    {
        Notification::fake();
        $licenceRequest = LicenceRequest::factory()->create();

        $this->travel(20)->days();
        $this->remind();
        $this->travel(10)->days();
        $this->remind();

        Notification::assertSentToTimes($licenceRequest->user, LicenceRequestUnfinished::class, 1);
    }

    public function test_only_requests_waiting_for_the_requester_are_reminded(): void
    {
        Notification::fake();
        $championship = Championship::factory()->openForEnrollment()->create();

        $enrolled = $this->enrolledRequest($championship, EnrollmentStatus::Submitted);
        $toFix = LicenceRequest::factory()->completed()->withAllDocuments()->create();
        $toFix->changeRequests()->create(['section' => LicenceRequestSection::Holder, 'note' => 'Check the birth place.']);
        $missingDocuments = LicenceRequest::factory()->submitted()->create();
        $withdrawn = $this->enrolledRequest($championship, EnrollmentStatus::Withdrawn);
        $rejected = $this->enrolledRequest($championship, EnrollmentStatus::Rejected);
        $withOrganizer = LicenceRequest::factory()->completed()->withAllDocuments()->create();
        $verified = LicenceRequest::factory()->verified()->create();
        $pastYear = LicenceRequest::factory()->create(['validity_year' => 2025]);

        $this->travel(4)->days();
        $this->remind();

        foreach ([$enrolled, $toFix, $missingDocuments] as $licenceRequest) {
            Notification::assertSentToTimes($licenceRequest->user, LicenceRequestUnfinished::class, 1);
        }

        foreach ([$withdrawn, $rejected, $withOrganizer, $verified, $pastYear] as $licenceRequest) {
            Notification::assertNotSentTo($licenceRequest->user, LicenceRequestUnfinished::class);
        }
    }

    public function test_the_email_lists_what_is_missing_and_opens_the_checklist(): void
    {
        $championship = Championship::factory()->openForEnrollment()->create(['title' => 'BKQ 2027']);
        $licenceRequest = LicenceRequest::factory()->submitted()->create();
        $enrollment = Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create();
        LicenceRequestDocument::factory()->for($licenceRequest)->create(['document' => LicenceDocument::IdentityDocument]);

        $text = $this->emailText($licenceRequest);

        $this->assertStringContainsString('BKQ 2027', $text);
        $this->assertStringContainsString(LicenceDocument::MedicalCertificate->label(), $text);
        $this->assertStringNotContainsString(LicenceDocument::IdentityDocument->label(), $text);
        $this->assertStringNotContainsString(LicenceRequestSection::Holder->label().',', $text);

        $licenceRequest->user->notify(new LicenceRequestUnfinished($licenceRequest));

        $this->actingAs($licenceRequest->user)
            ->followingRedirects()
            ->get(route('notifications.open', $licenceRequest->user->notifications()->sole()->getKey()))
            ->assertViewIs('my-enrollment.show')
            ->assertViewHas('enrollment', fn (Enrollment $shown): bool => $shown->is($enrollment));
    }

    public function test_the_email_lists_only_what_the_organizer_flagged(): void
    {
        $licenceRequest = LicenceRequest::factory()->submitted()->withAllDocuments()->create();
        $licenceRequest->changeRequests()->create(['section' => LicenceRequestSection::Holder, 'note' => 'Check the birth place.']);

        $this->assertStringContainsString(__('Still to fix or add: :items.', ['items' => LicenceRequestSection::Holder->label()]), $this->emailText($licenceRequest));
    }

    public function test_the_email_can_be_turned_off_from_the_notification_settings(): void
    {
        $licenceRequest = LicenceRequest::factory()->create();
        $user = $licenceRequest->user;

        $this->actingAs($user)->get(route('notifications.edit'))->assertSee(NotificationType::LicenceRequestUnfinished->label());

        $user->update(['notification_preferences' => [NotificationType::LicenceRequestUnfinished->value => false]]);

        $this->assertFalse((new LicenceRequestUnfinished($licenceRequest))->shouldSend($user, 'mail'));
    }

    private function remind(): void
    {
        $this->artisan('licence-requests:remind-unfinished')->assertSuccessful();
    }

    private function enrolledRequest(Championship $championship, EnrollmentStatus $status): LicenceRequest
    {
        $licenceRequest = LicenceRequest::factory()->create();
        Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create(['status' => $status]);

        return $licenceRequest;
    }

    private function emailText(LicenceRequest $licenceRequest): string
    {
        $notification = new LicenceRequestUnfinished($licenceRequest->fresh());
        $notification->id = (string) Str::uuid();

        return implode("\n", $notification->toMail(User::factory()->make())->introLines);
    }
}
