<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Features\LicencesAndEnrollments;
use App\Features\PromoCodes;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\User;
use App\View\Components\WelcomeNewUser;
use Database\Factories\LicenceFactory;
use Laravel\Pennant\Feature;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class DashboardEnrollmentsTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    public function test_the_dashboard_proposes_the_championships_open_for_enrollment(): void
    {
        $open = $this->championship('Open championship', opensInDays: -1, closesInDays: 10);
        $future = $this->championship('Future championship', opensInDays: 5, closesInDays: 10);
        $closed = $this->championship('Closed championship', opensInDays: -10, closesInDays: -1);
        $disabled = $this->championship('Disabled championship', opensInDays: -1, closesInDays: 10, enabled: false);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Open for enrollment')
            ->assertSee('Open championship')
            ->assertSee(route('public.championships.enrollment', $open))
            ->assertDontSee(route('public.championships.enrollment', $future))
            ->assertDontSee(route('public.championships.enrollment', $closed))
            ->assertDontSee(route('public.championships.enrollment', $disabled));
    }

    public function test_new_drivers_are_invited_to_link_past_races_below_the_open_championships(): void
    {
        $this->championship('Open championship', opensInDays: -1, closesInDays: 10);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Get started')
            ->assertSeeInOrder(['Open championship', 'Raced with us before?', route('drivers.index')]);
    }

    public function test_new_drivers_get_started_by_linking_past_races_when_no_championship_is_open(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Get started')
            ->assertDontSee('Raced with us before?');
    }

    public function test_only_drivers_are_invited_to_link_past_races(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertTrue((new WelcomeNewUser)->shouldRender());

        $this->actingAs(User::factory()->organizer()->create());
        $this->assertFalse((new WelcomeNewUser)->shouldRender());
    }

    public function test_the_dashboard_lists_the_enrollments_of_the_user(): void
    {
        $user = User::factory()->create();
        $closed = $this->championship('Closed championship', opensInDays: -10, closesInDays: -1);
        $pending = Enrollment::factory()->for($closed)->for($user)->create();
        $confirmed = $this->championship('Confirmed championship', -10, -1);
        Enrollment::factory()->for($confirmed)->for($user)->confirmed()->create();
        $someoneElse = $this->championship('Someone else championship', -10, -1);
        Enrollment::factory()->for($someoneElse)->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Your enrollments')
            ->assertSee('Closed championship')
            ->assertSee(route('my-enrollments.show', $pending))
            ->assertSee(route('my-enrollments.show', $confirmed->enrollments()->sole()))
            ->assertDontSee(route('public.championships.enrollment', $someoneElse));
    }

    public function test_the_enrollments_show_the_drivers_next_step_with_the_withdrawn_ones_apart(): void
    {
        $user = User::factory()->create();
        $open = $this->championship('Open championship', opensInDays: -1, closesInDays: 10);
        $draft = LicenceRequest::factory()->withLicenceAndHolder(LicenceFactory::holder('Beatrice', 'Martinho'))->for($user)->create(['validity_year' => $open->start_at->year]);
        Enrollment::factory()->for($open)->waitingFor($draft)->create(['amount' => 20000, 'payment_status' => EnrollmentPaymentStatus::AwaitingPayment]);
        Enrollment::factory()->for($open)->for($user)->create(['status' => EnrollmentStatus::Withdrawn, 'licence_id' => null, 'licence_request_id' => null]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Enroll another driver')
            ->assertSeeInOrder(['Beatrice Martinho', 'Open championship', 'Pay €200.00', '4 things left for you', 'Withdrawn and rejected (1)', 'Holder not filled in yet']);

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $open))
            ->assertOk()
            ->assertSeeInOrder(['Beatrice Martinho', 'Pay €200.00', 'Withdrawn and rejected (1)', 'Holder not filled in yet', 'Enroll another driver']);
    }

    public function test_the_dashboard_lets_drivers_with_early_access_enter_a_promo_code(): void
    {
        $driver = User::factory()->create();

        $this->actingAs($driver)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('promo-codes.find'));

        Feature::for($driver)->activate(PromoCodes::class);

        $this->actingAs($driver)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Have a promo code?')
            ->assertSee(route('promo-codes.find'));

        $this->get(route('my-licences.index'))
            ->assertOk()
            ->assertDontSee(route('promo-codes.find'));
    }

    public function test_the_dashboard_has_no_enrollments_without_early_access(): void
    {
        Feature::define(LicencesAndEnrollments::class, fn () => false);
        Feature::flushCache();

        $this->championship('Open championship', opensInDays: -1, closesInDays: 10);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Open for enrollment')
            ->assertDontSee(route('promo-codes.find'));
    }

    private function championship(string $title, int $opensInDays, int $closesInDays, bool $enabled = true): Championship
    {
        $championship = Championship::factory()
            ->openForEnrollment(opensAt: now()->addDays($opensInDays), closesAt: now()->addDays($closesInDays))
            ->create(['title' => $title]);

        if (! $enabled) {
            $championship->enrollment->enabled = false;
            $championship->save();
        }

        return $championship;
    }
}
