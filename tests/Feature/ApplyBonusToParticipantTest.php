<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\ParticipantRegistered;
use App\Events\ParticipantUpdated;
use App\Listeners\ApplyBonusToParticipant;
use App\Models\Bonus;
use App\Models\Category;
use App\Models\Championship;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Race;
use Illuminate\Support\Facades\DB;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ApplyBonusToParticipantTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_bonus_not_applied_twice()
    {
        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()
            ->recycle($race->championship)

            ->create([
                'driver_licence' => 'D0001',
                'driver_licence_hash' => hash('sha512', 'D0001'),
                'amount' => 2,
            ]);

        $bonus->usages()->attach($participant);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertEquals(1, $participant->bonuses()->count());

    }

    public function test_bonus_applied_when_national_race()
    {
        $race = Race::factory()->national()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()
            ->recycle($race->championship)

            ->create([
                'driver_licence' => 'D0001',
                'driver_licence_hash' => hash('sha512', 'D0001'),
                'amount' => 2,
            ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertEquals(1, $participant->bonuses()->count());

    }

    public function test_bonus_applied_when_international_race()
    {
        $race = Race::factory()->international()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()
            ->recycle($race->championship)

            ->create([
                'driver_licence' => 'D0001',
                'driver_licence_hash' => hash('sha512', 'D0001'),
                'amount' => 2,
            ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertEquals(1, $participant->bonuses()->count());

    }

    public function test_credit_bonus_used()
    {
        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()->recycle($race->championship)->create([
            'driver_licence' => 'D0001',
            'driver_licence_hash' => hash('sha512', 'D0001'),
            'amount' => 1,
        ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $participant_bonuses = $participant->bonuses;

        $this->assertEquals(1, $participant_bonuses->count());
        $this->assertEquals(config('races.bonus_amount'), $participant_bonuses->first()->pivot->amount);
    }

    public function test_balance_bonus_used()
    {
        $championship = Championship::factory()->withBalanceBonus()->create();

        $race = Race::factory()->recycle($championship)->create();

        $category = Category::factory()->recycle($championship)->withPrice(5000)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()->recycle($race->championship)->create([
            'driver_licence' => 'D0001',
            'driver_licence_hash' => hash('sha512', 'D0001'),
            'amount' => 10000,
        ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $participant_bonuses = $participant->bonuses;

        $this->assertEquals(1, $participant_bonuses->count());
        $this->assertEquals(5000, $participant_bonuses->first()->pivot->amount);

        $freshBonus = $bonus->fresh();

        $this->assertEquals(5000, $freshBonus->remaining);
    }

    public function test_bonus_not_applied_when_payment_confirmed(): void
    {
        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create(['payment_confirmed_at' => now()]);

        Bonus::factory()
            ->recycle($race->championship)
            ->create([
                'driver_licence' => 'D0001',
                'driver_licence_hash' => hash('sha512', 'D0001'),
                'amount' => 2,
            ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertEquals(0, $participant->bonuses()->count());
    }

    public function test_bonus_not_applied_when_payment_submitted(): void
    {
        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        Payment::factory()->forParticipant($participant)->create();

        Bonus::factory()
            ->recycle($race->championship)
            ->create([
                'driver_licence' => 'D0001',
                'driver_licence_hash' => hash('sha512', 'D0001'),
                'amount' => 2,
            ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertEquals(0, $participant->bonuses()->count());
    }

    public function test_bonus_matched_via_fiscal_code_when_licence_does_not_match()
    {
        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($race->championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D9999',
                'fiscal_code' => 'RCRJHN80A01H501U',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()->recycle($race->championship)->create([
            'driver_licence' => 'D0001',
            'driver_licence_hash' => hash('sha512', 'D0001'),
            'driver_fiscal_code' => 'RCRJHN80A01H501U',
            'driver_fiscal_code_hash' => hash('sha512', 'rcrjhn80a01h501u'),
            'amount' => 1,
        ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $participant_bonuses = $participant->bonuses;

        $this->assertEquals(1, $participant_bonuses->count());
        $this->assertEquals(config('races.bonus_amount'), $participant_bonuses->first()->pivot->amount);
    }

    public function test_balance_bonus_used_using_sum_load()
    {
        $championship = Championship::factory()->withBalanceBonus()->create();

        $race = Race::factory()->recycle($championship)->create();

        $category = Category::factory()->recycle($championship)->withPrice(5000)->create();

        $participant = Participant::factory()
            ->for($race)
            ->for($championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 100,
            ])
            ->create();

        $bonus = Bonus::factory()->recycle($race->championship)->create([
            'driver_licence' => 'D0001',
            'driver_licence_hash' => hash('sha512', 'D0001'),
            'amount' => 10000,
        ]);

        $event = new ParticipantRegistered($participant, $race);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $participant_bonuses = $participant->bonuses;

        $this->assertEquals(1, $participant_bonuses->count());
        $this->assertEquals(5000, $participant_bonuses->first()->pivot->amount);

        $freshBonus = $bonus->fresh()->loadSum(['usages as used_amount' => function ($query) {
            $query->select(DB::raw('sum(amount)'));
        }], 'used_amount');

        $this->assertEquals(5000, $freshBonus->remaining);
    }

    public function test_balance_bonus_used_beyond_the_race_fee_is_given_back_even_after_payment()
    {
        $championship = Championship::factory()->withBalanceBonus()->create();

        $race = Race::factory()->recycle($championship)->create();

        $category = Category::factory()->recycle($championship)->withPrice(12000)->create();

        $bonus = Bonus::factory()->recycle($championship)->create(['amount' => 20000]);

        $participant = Participant::factory()
            ->for($race)
            ->for($championship)
            ->category($category)
            ->usingBalance(bonus: $bonus, used_amount: 18000)
            ->create(['payment_confirmed_at' => now()]);

        $event = new ParticipantUpdated($participant, $race, categoryChanged: true, licenceChanged: false);

        (new ApplyBonusToParticipant())->handle($event, function ($event) {
            return $event;
        });

        $this->assertSame(8000, $bonus->fresh()->remaining);
        $this->assertSame(-12000, $participant->fresh()->calculateParticipationCost()->discount);
    }
}
