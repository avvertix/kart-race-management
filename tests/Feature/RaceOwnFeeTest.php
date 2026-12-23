<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Championship;
use App\Models\Entitlement;
use App\Models\Licence;
use App\Models\Participant;
use App\Models\Race;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\CreateCompetitor;
use Tests\CreateDriver;
use Tests\CreateMechanic;
use Tests\CreateVehicle;
use Tests\TestCase;

/**
 * A Race's own fee is paid by everyone registering for it, whatever their Category; see ADR 0007.
 */
class RaceOwnFeeTest extends TestCase
{
    use CreateCompetitor;
    use CreateDriver;
    use CreateMechanic;
    use CreateVehicle;
    use FastRefreshDatabase;

    public function test_the_race_fee_wins_over_the_category_then_the_championship_fee(): void
    {
        $championship = Championship::factory()->create(['registration_price' => 10000]);
        $category = Category::factory()->recycle($championship)->withPrice(12000)->create();
        $categoryWithoutPrice = Category::factory()->recycle($championship)->create(['registration_price' => null]);

        $race = Race::factory()->recycle($championship)->create(['registration_price' => 8000]);
        $existingRace = Race::factory()->recycle($championship)->create();
        $freeRace = Race::factory()->recycle($championship)->create(['registration_price' => 0]);

        $this->assertSame(8000, $race->feeFor($category));
        $this->assertSame(12000, $existingRace->feeFor($category));
        $this->assertSame(10000, $existingRace->feeFor($categoryWithoutPrice));
        $this->assertSame(0, $freeRace->feeFor($category));
    }

    public function test_the_race_fee_can_be_set_changed_and_cleared(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $race = ['start' => '2023-03-05', 'end' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Regional round'];

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), [...$race, 'registration_price' => '8000'])
            ->assertSessionHasNoErrors();

        $created = $championship->races()->sole();
        $this->assertSame(8000, $created->registration_price);

        $this->actingAs($user)
            ->put(route('races.update', $created), [...$race, 'registration_price' => '9000'])
            ->assertSessionHasNoErrors();

        $this->assertSame(9000, $created->fresh()->registration_price);

        $this->actingAs($user)
            ->put(route('races.update', $created), [...$race, 'registration_price' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($created->fresh()->registration_price);
    }

    public function test_negative_and_non_integer_fees_are_refused(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        foreach (['-100', '80.5', 'free'] as $fee) {
            $this->actingAs($user)
                ->from(route('championships.races.create', $championship))
                ->post(route('championships.races.store', $championship), ['start' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Regional round', 'registration_price' => $fee])
                ->assertSessionHasErrors('registration_price');
        }

        $this->assertSame(0, $championship->races()->count());
    }

    public function test_a_promo_code_discounts_the_race_fee_and_tires_are_added_on_top(): void
    {
        Notification::fake();

        $championship = Championship::factory()->create(['bonus_enabled' => false, 'entitlements_enabled' => true]);
        $category = Category::factory()->recycle($championship)->withPrice(12000)->withTireState(['price' => 2500])->create();
        $race = Race::factory()->recycle($championship)->create(['registration_price' => 8000]);
        $entitlement = Entitlement::factory()->recycle($championship)->create(['licence_hash' => Licence::hashNumber('D0001'), 'amount' => 1, 'remaining' => 1]);

        $this->travelTo($race->registration_closes_at->subHour());

        $this->post(route('races.registration.store', $race), [
            'bib' => 100,
            'category' => $category->ulid,
            ...$this->generateValidDriver(),
            ...$this->generateValidCompetitor(),
            ...$this->generateValidMechanic(),
            ...$this->generateValidVehicle(),
            'consent_privacy' => true,
        ])->assertSessionHasNoErrors();

        $participant = Participant::query()->sole();

        $this->assertSame(8000, $participant->cost->registration_cost);
        $this->assertSame(-8000, $participant->cost->discount);
        $this->assertSame(2500, $participant->cost->total());
        $this->assertSame(0, $entitlement->fresh()->remaining);
        $this->assertSame([8000], DB::table('participant_entitlement')->pluck('amount')->map(fn ($amount) => (int) $amount)->all());
    }
}
