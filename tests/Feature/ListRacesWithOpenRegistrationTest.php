<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Race;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ListRacesWithOpenRegistrationTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_hidden_races_are_not_listed_whether_registration_is_open_or_the_race_is_running(): void
    {
        $open = ['registration_opens_at' => now()->subDay(), 'registration_closes_at' => now()->addDay(), 'event_start_at' => now()->addDays(2), 'event_end_at' => now()->addDays(2)];
        $running = ['registration_opens_at' => now()->subDays(7), 'registration_closes_at' => now()->subHour(), 'event_start_at' => now()->subMinutes(30), 'event_end_at' => now()->addHours(8)];

        Race::factory()->create([...$open, 'title' => 'Open visible race', 'hide' => false]);
        Race::factory()->create([...$open, 'title' => 'Open hidden race', 'hide' => true]);
        Race::factory()->create([...$running, 'title' => 'Running visible race', 'hide' => false]);
        Race::factory()->create([...$running, 'title' => 'Running hidden race', 'hide' => true]);

        $this->get(route('welcome'))
            ->assertOk()
            ->assertSee('Open visible race')
            ->assertSee('Running visible race')
            ->assertDontSee('Open hidden race')
            ->assertDontSee('Running hidden race');
    }
}
