<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Enrollments\CreateEnrollment;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\User;
use App\Notifications\EnrollmentBalanceDue;
use App\Notifications\EnrollmentPaymentAllowed;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class EnrollmentBankDetailsTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'races.organizer.bank' => 'Organizer Bank',
            'races.organizer.bank_account' => 'ORGANIZER-IBAN',
            'races.organizer.bank_holder' => 'Organizer Holder',
        ]);
    }

    /**
     * @return array<string, array{0: array<string, ?string>, 1: array<int, string>}>
     */
    public static function bankDetails(): array
    {
        return [
            'championship account' => [
                ['bank_account' => 'CHAMPIONSHIP-IBAN', 'bank_name' => 'Championship Bank', 'bank_holder' => 'Championship Holder'],
                ['Championship Holder', 'Championship Bank', 'CHAMPIONSHIP-IBAN'],
            ],
            'no holder on the championship' => [
                ['bank_account' => 'CHAMPIONSHIP-IBAN', 'bank_name' => 'Championship Bank', 'bank_holder' => null],
                ['Organizer Holder', 'Championship Bank', 'CHAMPIONSHIP-IBAN'],
            ],
            'nothing on the championship' => [
                ['bank_account' => '', 'bank_name' => null, 'bank_holder' => null],
                ['Organizer Holder', 'Organizer Bank', 'ORGANIZER-IBAN'],
            ],
        ];
    }

    /**
     * @param  array<string, ?string>  $settings
     * @param  array<int, string>  $expected
     */
    #[DataProvider('bankDetails')]
    public function test_the_enrollment_page_shows_the_account_to_pay_to(array $settings, array $expected): void
    {
        $enrollment = $this->enrollmentToPay($settings);

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertOk()
            ->assertSeeTextInOrder($expected);
    }

    /**
     * @param  array<string, ?string>  $settings
     * @param  array<int, string>  $expected
     */
    #[DataProvider('bankDetails')]
    public function test_the_payment_emails_tell_the_account_to_pay_to(array $settings, array $expected): void
    {
        $enrollment = $this->enrollmentToPay($settings);

        foreach ([new EnrollmentPaymentAllowed($enrollment), new EnrollmentBalanceDue($enrollment)] as $notification) {
            $this->assertContains('Pay by bank transfer to: '.implode(', ', $expected), $this->linesOf($notification, $enrollment->user));
        }
    }

    /**
     * @param  array<string, ?string>  $settings
     */
    private function enrollmentToPay(array $settings): Enrollment
    {
        $championship = Championship::factory()->openForEnrollment(amount: 18000)->withBankAccount($settings)->create();
        $user = User::factory()->create();
        $licence = Licence::factory()->verified()->for($user)->create(['validity_year' => $championship->start_at->year]);

        return app(CreateEnrollment::class)($user, $championship, $licence, null, null, $championship->enrollmentOptions()->sole())->fresh();
    }

    /**
     * @return array<int, string>
     */
    private function linesOf(EnrollmentPaymentAllowed|EnrollmentBalanceDue $notification, User $user): array
    {
        $notification->id = (string) Str::uuid();

        return $notification->toMail($user)->introLines;
    }
}
