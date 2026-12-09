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
        $response->assertSee('href="'.route('championships.edit', $championship).'"', false);
        $response->assertDontSee('href="'.route('championships.licence-settings.edit', $championship).'"', false);
        $response->assertDontSee('href="'.route('championships.categories.index', $championship).'"', false);
        $response->assertDontSee('href="'.route('championships.duplicate-drivers.index', $championship).'"', false);

        $settings = $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.licence-settings.edit', $championship));

        $settings->assertOk();
        $settings->assertSeeInOrder([
            route('championships.edit', $championship),
            route('championships.enrollment-settings.edit', $championship),
            route('championships.licence-settings.edit', $championship),
            route('championships.categories.index', $championship),
            route('championships.tire-options.index', $championship),
            route('championships.point-schemes.index', $championship),
            route('championships.penalties.index', $championship),
        ], false);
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
