<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\User;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class ChampionshipNavigationTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    public function test_the_organizer_opens_the_settings_from_their_tab(): void
    {
        $championship = Championship::factory()->create();

        $response = $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.show', $championship));

        $response->assertOk();
        $response->assertSeeInOrder([
            'data-tab="4"', 'href="'.route('championships.edit', $championship).'"', __('Settings'),
            __('More'),
            __('Settings'), 'href="'.route('championships.edit', $championship).'"', 'href="'.route('championships.licence-settings.edit', $championship).'"',
        ], false);
        $response->assertSee('championshipTabs({ onSettings: false })', false);
        $response->assertDontSee('href="'.route('championships.duplicate-drivers.index', $championship).'"', false);

        $settings = $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.licence-settings.edit', $championship));

        $settings->assertOk();
        $settings->assertSeeInOrder([
            route('championships.edit', $championship),
            route('championships.registration-settings.edit', $championship),
            route('championships.enrollment-settings.edit', $championship),
            route('championships.licence-settings.edit', $championship),
            route('championships.payment-settings.edit', $championship),
            route('championships.categories.index', $championship),
            route('championships.tire-options.index', $championship),
            route('championships.point-schemes.index', $championship),
            route('championships.penalties.index', $championship),
        ], false);
    }

    public function test_each_settings_page_holds_its_own_forms(): void
    {
        $championship = Championship::factory()->create();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('championships.edit', $championship))
            ->assertOk()
            ->assertSee('action="'.route('championships.update', $championship).'"', false)
            ->assertSee('action="'.route('championships.banner.store', $championship).'"', false)
            ->assertDontSee('action="'.route('championships.payment.update', $championship).'"', false)
            ->assertDontSee('action="'.route('championships.bib-settings.update', $championship).'"', false);

        $this->actingAs($organizer)
            ->get(route('championships.registration-settings.edit', $championship))
            ->assertOk()
            ->assertSee('action="'.route('championships.registration-form.update', $championship).'"', false)
            ->assertSee('action="'.route('championships.bib-settings.update', $championship).'"', false)
            ->assertSeeLivewire('wildcard-settings');

        $this->actingAs($organizer)
            ->get(route('championships.payment-settings.edit', $championship))
            ->assertOk()
            ->assertSee('action="'.route('championships.payment.update', $championship).'"', false)
            ->assertSee('action="'.route('championships.entitlement-settings.update', $championship).'"', false)
            ->assertSee('action="'.route('championships.bonus-settings.update', $championship).'"', false);
    }

    public function test_the_settings_pages_need_permission_to_update_the_championship(): void
    {
        $championship = Championship::factory()->create();

        $this->actingAs(User::factory()->racemanager()->create())
            ->get(route('championships.registration-settings.edit', $championship))
            ->assertForbidden();

        $this->actingAs(User::factory()->racemanager()->create())
            ->get(route('championships.payment-settings.edit', $championship))
            ->assertForbidden();
    }

    public function test_the_former_bonus_settings_page_leads_to_the_payment_settings(): void
    {
        $championship = Championship::factory()->create();

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.bonus-settings.edit', $championship))
            ->assertRedirectToRoute('championships.payment-settings.edit', $championship);
    }

    public function test_the_settings_tab_opens_the_first_setting_the_user_can_see(): void
    {
        $championship = Championship::factory()->create();

        $response = $this->actingAs(User::factory()->tireagent()->create())
            ->get(route('championships.categories.index', $championship));

        $response->assertOk();
        $response->assertSee('href="'.route('championships.categories.index', $championship).'"', false);
        $response->assertSee('href="'.route('championships.tire-options.index', $championship).'"', false);
        $response->assertDontSee('href="'.route('championships.edit', $championship).'"', false);
        $response->assertDontSee('href="'.route('championships.licence-settings.edit', $championship).'"', false);
    }

    public function test_the_tabs_that_do_not_fit_are_also_in_the_more_menu(): void
    {
        $championship = Championship::factory()->create();

        $response = $this->actingAs(User::factory()->tireagent()->create())
            ->get(route('championships.tire-options.index', $championship));

        $response->assertOk();
        $response->assertSeeInOrder([
            'data-tab="0"', __('Races'),
            'data-tab="1"', __('Participants'),
            __('Settings').'<span class="lg:hidden"> · '.__('Tires').'</span>',
            __('More'),
            'href="'.route('championships.show', $championship).'"', 'x-show="hidden.includes(0)"',
            __('Settings'),
            'href="'.route('championships.categories.index', $championship).'"',
            'href="'.route('championships.tire-options.index', $championship).'"', 'aria-current="page"',
            'href="'.route('championships.point-schemes.index', $championship).'"',
        ], false);
        $response->assertSee('championshipTabs({ onSettings: true })', false);
        $response->assertDontSee('href="'.route('championships.edit', $championship).'"', false);
    }

    public function test_duplicate_drivers_open_from_the_participants(): void
    {
        $championship = Championship::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('championships.participants.index', $championship))
            ->assertOk()
            ->assertSee('href="'.route('championships.duplicate-drivers.index', $championship).'"', false);
    }

    public function test_the_enrollments_tab_counts_the_enrollments_to_process(): void
    {
        $championship = Championship::factory()->create();
        Enrollment::factory()->for($championship)->count(3)->create();
        Enrollment::factory()->for($championship)->confirmed()->create();

        $this->assertSame(3, $championship->enrollmentsToProcessCount());

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.show', $championship))
            ->assertOk()
            ->assertSeeInOrder([route('championships.enrollments.index', $championship), __('Enrollments'), '3'], false);
    }
}
