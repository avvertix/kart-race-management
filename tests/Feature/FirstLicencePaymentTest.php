<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Enrollments\ChangeEnrollmentOption;
use App\Actions\SubmitPaymentProof;
use App\Data\LicenceSettingsData;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStep;
use App\Livewire\LicenceRequestForm;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\DriverLicence;
use App\Models\Enrollment;
use App\Models\EnrollmentOption;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\PaymentChannelType;
use App\Models\User;
use App\Notifications\EnrollmentBalanceDue;
use App\Notifications\EnrollmentPaymentAllowed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class FirstLicencePaymentTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('payments');
        Notification::fake();
        config(['licences.enabled_types' => [], 'licences.renewal_price' => null]);
    }

    /**
     * @return array<string, array{0: array<int, string>, 1: ?string, 2: bool, 3: array<int, int>, 4: array<int, int>, 5: bool}>
     */
    public static function licencePrices(): array
    {
        $national = [DriverLicence::LOCAL_NATIONAL->value];

        return [
            'one type, covered' => [['asi.lkm'], null, true, [], [], false],
            'one type, single price' => [['asi.lkm'], '50', false, [], [], false],
            'one type, price range' => [['asi.lkm'], '50-80', false, [], [], true],
            'one type, no price' => [['asi.lkm'], null, false, [], [], true],
            'several types, covered' => [['asi.lkm', 'asi.ma'], null, true, [], [], true],
            'every type' => [[], '50', true, [], [], true],
            'one driver type beside a mechanic one' => [['asi.lkm', 'asi.mechanic'], null, true, [], [], false],
            'one type accepted by the option' => [['aci.naz-e', 'aci.int-e'], null, true, $national, [], false],
            'one type accepted by the championship' => [['aci.naz-e', 'aci.int-e'], null, true, [], $national, false],
        ];
    }

    /**
     * @param  array<int, string>  $types
     * @param  array<int, int>  $optionCategories
     * @param  array<int, int>  $championshipCategories
     */
    #[DataProvider('licencePrices')]
    public function test_a_first_licence_waits_for_the_go_ahead_unless_its_price_is_certain(array $types, ?string $price, bool $covers, array $optionCategories, array $championshipCategories, bool $waits): void
    {
        config(['licences.enabled_types' => $types, 'licences.renewal_price' => $price]);
        $enrollment = $this->enrollment(
            option: ['covers_licence_renewal' => $covers, 'licence_categories' => $optionCategories],
            championship: ['licences' => new LicenceSettingsData(accepted_driver_licences: $championshipCategories)],
        );

        $this->assertSame($waits, $enrollment->waitsForPaymentGoAhead());
        $this->assertSame(! $waits, $enrollment->user->can('pay', $enrollment));
    }

    public function test_licences_renewals_and_unanswered_requests_are_paid_straight_away(): void
    {
        $renewal = $this->enrollment(request: ['is_first_licence' => false, 'previous_licence_number' => 'A1']);
        $unanswered = $this->enrollment(request: ['is_first_licence' => null]);
        $licence = $this->enrollment();
        $licence->update(['licence_id' => Licence::factory()->for($licence->user)->create()->getKey()]);

        foreach ([$renewal, $unanswered, $licence] as $enrollment) {
            $this->assertFalse($enrollment->fresh()->waitsForPaymentGoAhead());

            app(SubmitPaymentProof::class)($enrollment, $this->proof());

            $this->assertSame(EnrollmentPaymentStatus::PaymentSubmitted, $enrollment->fresh()->payment_status);
        }
    }

    public function test_a_free_option_never_waits(): void
    {
        $this->assertFalse($this->enrollment(option: ['amount' => 0])->waitsForPaymentGoAhead());
    }

    public function test_while_waiting_only_the_payment_is_closed_and_the_page_says_why(): void
    {
        $enrollment = $this->enrollment(option: ['reserves_race_number' => true]);
        BibReservation::factory()->for($enrollment->championship)->pending()->create(['enrollment_id' => $enrollment->getKey(), 'bib' => 27]);

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertOk()
            ->assertSee('27')
            ->assertSee('Payment not open yet')
            ->assertSeeLivewire(LicenceRequestForm::class)
            ->assertDontSee(route('my-enrollments.payment.store', $enrollment));

        $this->actingAs($enrollment->user)
            ->get(route('licence-requests.show', $enrollment->licenceRequest))
            ->assertRedirect(route('my-enrollments.show', $enrollment));

        $this->actingAs($enrollment->user)
            ->post(route('my-enrollments.payment.store', $enrollment), ['proof' => $this->proof()])
            ->assertForbidden();

        $this->expectException(ValidationException::class);

        try {
            app(SubmitPaymentProof::class)($enrollment, $this->proof());
        } finally {
            $this->assertDatabaseCount('payments', 0);
            $this->assertSame([], Storage::disk('payments')->allFiles());
        }
    }

    public function test_the_organizer_finds_the_enrollment_and_opens_the_payment(): void
    {
        $enrollment = $this->enrollment(option: ['deposit_amount' => 20000, 'balance_due_on' => now()->addMonths(2)]);
        $organizer = User::factory()->organizer()->create();

        $this->assertContains(EnrollmentStep::PaymentGoAhead, $enrollment->steps());

        $this->actingAs($organizer)
            ->get(route('enrollments.index', ['step' => EnrollmentStep::PaymentGoAhead->value]))
            ->assertSee(route('enrollments.show', $enrollment));

        $this->actingAs($organizer)
            ->get(route('enrollments.show', $enrollment))
            ->assertSee('Go ahead with the payment');

        $this->actingAs($organizer)
            ->post(route('enrollments.payment.allow', $enrollment))
            ->assertRedirect(route('enrollments.show', $enrollment))
            ->assertSessionHasNoErrors();

        $enrollment = $enrollment->fresh();

        $this->assertFalse($enrollment->waitsForPaymentGoAhead());
        $this->assertSame($organizer->getKey(), $enrollment->payment_allowed_by);
        $this->assertTrue($enrollment->user->can('pay', $enrollment));

        Notification::assertSentTo($enrollment->user, EnrollmentPaymentAllowed::class, function (EnrollmentPaymentAllowed $notification) use ($enrollment): bool {
            $notification->id = 'test';

            return in_array('To pay now: €200.00.', $notification->toMail($enrollment->user)->introLines, true);
        });

        $this->actingAs($organizer)
            ->post(route('enrollments.payment.allow', $enrollment))
            ->assertSessionHasErrors('payment');
    }

    public function test_only_organizers_give_the_go_ahead(): void
    {
        $enrollment = $this->enrollment();

        $this->actingAs($enrollment->user)
            ->post(route('enrollments.payment.allow', $enrollment))
            ->assertForbidden();

        $this->assertTrue($enrollment->fresh()->waitsForPaymentGoAhead());
    }

    public function test_a_payment_recorded_by_the_organizer_counts_as_the_go_ahead(): void
    {
        $enrollment = $this->enrollment();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->post(route('enrollments.payment.record', $enrollment), ['channel' => PaymentChannelType::CASH->value, 'amount' => '100'])
            ->assertSessionHasNoErrors();

        $enrollment = $enrollment->fresh();

        $this->assertNotNull($enrollment->payment_allowed_at);
        $this->assertTrue($enrollment->user->can('pay', $enrollment));
    }

    public function test_changing_option_asks_for_the_go_ahead_again_unless_something_was_paid(): void
    {
        $organizer = User::factory()->organizer()->create();
        $unpaid = $this->enrollment();
        $paid = $this->enrollment();

        $this->actingAs($organizer)->post(route('enrollments.payment.allow', $unpaid));
        $this->actingAs($organizer)->post(route('enrollments.payment.record', $paid), ['channel' => PaymentChannelType::CASH->value, 'amount' => '100']);

        foreach ([[$unpaid, true], [$paid, false]] as [$enrollment, $waits]) {
            $gold = EnrollmentOption::factory()->for($enrollment->championship)->create(['amount' => 95000]);

            app(ChangeEnrollmentOption::class)($enrollment, $gold);

            $this->assertSame($waits, $enrollment->fresh()->waitsForPaymentGoAhead());
        }
    }

    public function test_the_balance_reminder_waits_for_the_go_ahead(): void
    {
        $enrollment = $this->enrollment(option: ['deposit_amount' => 20000, 'balance_due_on' => now()->addDays(3)]);

        $this->artisan('enrollments:remind-balance')->assertSuccessful();

        Notification::assertNotSentTo($enrollment->user, EnrollmentBalanceDue::class);
        $this->assertNull($enrollment->fresh()->balance_reminded_at);
    }

    /**
     * An Enrollment waiting for the draft of a first licence, with an option of €600 covering the licence.
     *
     * @param  array<string, mixed>  $option
     * @param  array<string, mixed>  $championship
     * @param  array<string, mixed>  $request
     */
    private function enrollment(array $option = [], array $championship = [], array $request = []): Enrollment
    {
        $championship = Championship::factory()->openForEnrollment()->create($championship);
        $option = EnrollmentOption::factory()->for($championship)->create(['amount' => 60000, 'covers_licence_renewal' => true, ...$option]);
        $licenceRequest = LicenceRequest::factory()->create([
            'is_first_licence' => true,
            'previous_licence_number' => null,
            'validity_year' => $championship->start_at->year,
            ...$request,
        ]);

        return Enrollment::factory()->for($championship)->waitingFor($licenceRequest)->create([
            'enrollment_option_id' => $option->getKey(),
            'amount' => $option->amount,
            'deposit_amount' => $option->deposit_amount,
            'balance_due_on' => $option->balance_due_on,
            'payment_status' => $option->amount === 0 ? EnrollmentPaymentStatus::NotDue : EnrollmentPaymentStatus::AwaitingPayment,
        ]);
    }

    private function proof(): UploadedFile
    {
        return UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf');
    }
}
