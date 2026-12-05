<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EntitlementMode;
use App\Enums\PromoCodeStatus;
use App\Features\LicencesAndEnrollments;
use App\Models\Category;
use App\Models\Championship;
use App\Models\ChampionshipAward;
use App\Models\Participant;
use App\Models\ParticipantResult;
use App\Models\PromoCode;
use App\Models\Race;
use App\Models\RunResult;
use App\Models\User;
use Laravel\Pennant\Feature;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class AwardPrizeCodeTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    private ChampionshipAward $award;

    /**
     * @var array<int, Participant>
     */
    private array $drivers;

    protected function setUp(): void
    {
        parent::setUp();

        $past = Championship::factory()->create(['title' => 'Kartsport 2025', 'start_at' => '2025-03-01', 'end_at' => '2025-11-30']);
        $category = Category::factory()->create(['championship_id' => $past->getKey()]);
        $race = Race::factory()->create(['championship_id' => $past->getKey()]);
        $runResult = RunResult::factory()->published()->create(['race_id' => $race->getKey()]);

        foreach ([['Alice', 'Smith', 10, 25], ['Bob', 'Jones', 20, 18], ['Carla', 'Bianchi', 30, 10]] as [$firstName, $lastName, $bib, $points]) {
            $participant = Participant::factory()->create(['championship_id' => $past->getKey(), 'race_id' => $race->getKey(), 'first_name' => $firstName, 'last_name' => $lastName, 'bib' => $bib]);

            ParticipantResult::factory()->create(['run_result_id' => $runResult->getKey(), 'participant_id' => $participant->getKey(), 'category_id' => $category->getKey(), 'points' => $points]);

            $this->drivers[] = $participant;
        }

        $this->award = ChampionshipAward::factory()->create(['championship_id' => $past->getKey(), 'category_id' => $category->getKey(), 'name' => 'KZ2']);
    }

    public function test_each_position_gets_its_own_amount_as_an_unclaimed_code(): void
    {
        $next = $this->championshipWithPromoCodes('Kartsport 2026', '2026-03-01');
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('awards.show', $this->award))
            ->assertSee(route('awards.prize-codes.create', $this->award));

        $page = $this->actingAs($organizer)
            ->get(route('awards.prize-codes.create', $this->award))
            ->assertSuccessful()
            ->assertSeeInOrder(['Alice Smith', 'Bob Jones', 'Carla Bianchi'])
            ->assertSee('name="championship" value="'.$next->uuid.'"', false)
            ->assertSee('Kartsport 2026')
            ->assertSee('value="'.EntitlementMode::Balance->value.'" checked', false)
            ->assertDontSee('value="'.EntitlementMode::Credit->value.'" checked', false);

        $this->assertSame(1, preg_match('/<input[^>]*name="prizes\[1\]\[amount\]"[^>]*>/', $page->getContent(), $amountInput));
        $this->assertDoesNotMatchRegularExpression('/value="[^"]+"/', $amountInput[0], 'No amount is suggested');

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), [
                'championship' => (string) $next->uuid,
                'mode' => EntitlementMode::Balance->value,
                'prizes' => [
                    1 => ['racer_hash' => $this->drivers[0]->racer_hash, 'amount' => '100.00'],
                    2 => ['racer_hash' => $this->drivers[1]->racer_hash, 'amount' => '50'],
                    3 => ['racer_hash' => $this->drivers[2]->racer_hash, 'amount' => ''],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('awards.prize-codes.create', $this->award));

        $codes = PromoCode::query()->orderBy('award_position')->get();

        $this->assertCount(2, $codes);

        [$first, $second] = $codes;

        $this->assertSame(1, $first->award_position);
        $this->assertSame(10000, $first->amount);
        $this->assertSame(2, $second->award_position);
        $this->assertSame(5000, $second->amount);
        $this->assertSame([EntitlementMode::Balance], $codes->pluck('mode')->unique()->values()->all());
        $this->assertSame('KZ2 - Kartsport 2025, position 1: Alice Smith (10)', $first->notes);

        foreach ($codes as $code) {
            $this->assertTrue($code->championship->is($next));
            $this->assertTrue($code->award->is($this->award));
            $this->assertSame(PromoCodeStatus::Unclaimed, $code->status);
            $this->assertNull($code->licence_hash);
            $this->assertNull($code->entitlement);
        }

        $this->actingAs($organizer)
            ->get(route('awards.prize-codes.create', $this->award))
            ->assertSee($first->code)
            ->assertSee($second->code)
            ->assertDontSee('name="prizes[1][amount]"', false)
            ->assertSee('name="prizes[3][amount]"', false);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.show', [$next, $first]))
            ->assertSee(route('awards.prize-codes.create', $this->award));
    }

    public function test_the_organizer_chooses_the_championship_when_several_accept_promo_codes(): void
    {
        $next = $this->championshipWithPromoCodes('Kartsport 2026', '2026-03-01');
        $this->championshipWithPromoCodes('Winter Cup 2026', '2026-11-01');
        $older = $this->championshipWithPromoCodes('Kartsport 2024', '2024-03-01');
        $withBonuses = Championship::factory()->create(['start_at' => '2026-04-01']);
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('awards.prize-codes.create', $this->award))
            ->assertSee(__('Which championship are the prizes for?'))
            ->assertSee('Kartsport 2026')
            ->assertSee('Winter Cup 2026')
            ->assertDontSee('Kartsport 2024')
            ->assertDontSee('name="championship" value="'.$next->uuid.'" checked', false);

        $prizes = ['mode' => EntitlementMode::Balance->value, 'prizes' => [1 => ['racer_hash' => $this->drivers[0]->racer_hash, 'amount' => '50']]];

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $prizes)
            ->assertSessionHasErrors('championship');

        foreach ([$older, $withBonuses] as $notOffered) {
            $this->actingAs($organizer)
                ->post(route('awards.prize-codes.store', $this->award), ['championship' => (string) $notOffered->uuid, ...$prizes])
                ->assertSessionHasErrors('championship');
        }

        $this->assertSame(0, PromoCode::query()->count());

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), ['championship' => (string) $next->uuid, ...$prizes])
            ->assertSessionHasNoErrors();

        $this->assertTrue(PromoCode::query()->sole()->championship->is($next));
    }

    public function test_a_position_gets_one_prize_for_the_driver_the_organizer_saw(): void
    {
        $next = $this->championshipWithPromoCodes('Kartsport 2026', '2026-03-01');
        $organizer = User::factory()->organizer()->create();

        $prize = fn (int $driver, string $amount = '1') => ['racer_hash' => $this->drivers[$driver]->racer_hash, 'amount' => $amount];
        $racePrizes = fn (array $prizes) => ['championship' => (string) $next->uuid, 'mode' => EntitlementMode::Credit->value, 'prizes' => $prizes];

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $racePrizes([1 => $prize(1)]))
            ->assertSessionHasErrors('prizes');

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $racePrizes([1 => $prize(0, '1.5')]))
            ->assertSessionHasErrors('prizes.1.amount');

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $racePrizes([1 => $prize(0, '')]))
            ->assertSessionHasErrors('prizes');

        $this->assertSame(0, PromoCode::query()->count());

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $racePrizes([1 => $prize(0, '2')]))
            ->assertSessionHasNoErrors();

        $this->assertSame(EntitlementMode::Credit, PromoCode::query()->sole()->mode);
        $this->assertSame(2, PromoCode::query()->sole()->amount);

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $this->award), $racePrizes([1 => $prize(0), 2 => $prize(1)]))
            ->assertSessionHasErrors('prizes.1');

        $this->assertSame(1, PromoCode::query()->count());
    }

    public function test_drivers_who_did_not_qualify_are_proposed_with_a_label_when_their_points_would_reward_them(): void
    {
        $next = $this->championshipWithPromoCodes('Kartsport 2026', '2026-03-01');
        $organizer = User::factory()->organizer()->create();
        $championship = $this->award->championship;
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $runResults = collect(range(1, 3))->map(fn () => RunResult::factory()->published()->create([
            'race_id' => Race::factory()->create(['championship_id' => $championship->getKey()])->getKey(),
        ]));

        $drivers = [];

        foreach ([['Regular', [10, 10, 5]], ['Second', [5, 5]], ['Occasional', [25]], ['Rare', [1]]] as [$firstName, $points]) {
            $drivers[$firstName] = Participant::factory()->create(['championship_id' => $championship->getKey(), 'first_name' => $firstName, 'last_name' => 'Driver']);

            foreach ($points as $index => $racePoints) {
                ParticipantResult::factory()->forParticipant($drivers[$firstName])->create(['run_result_id' => $runResults[$index]->getKey(), 'category_id' => $category->getKey(), 'points' => $racePoints]);
            }
        }

        $award = ChampionshipAward::factory()->bestNAsMinimum(2)->create(['championship_id' => $championship->getKey(), 'category_id' => $category->getKey(), 'name' => 'Best 2']);

        $this->actingAs($organizer)
            ->get(route('awards.prize-codes.create', ['award' => $award, 'positions' => 1]))
            ->assertSuccessful()
            ->assertSeeInOrder(['Occasional Driver', __('Not qualified: :count of :required races', ['count' => 1, 'required' => 2]), 'Regular Driver'])
            ->assertSee('name="prizes[3][amount]"', false)
            ->assertDontSee('Second Driver')
            ->assertDontSee('Rare Driver');

        $this->actingAs($organizer)
            ->post(route('awards.prize-codes.store', $award), [
                'championship' => (string) $next->uuid,
                'mode' => EntitlementMode::Balance->value,
                'prizes' => [3 => ['racer_hash' => $drivers['Occasional']->racer_hash, 'amount' => '20']],
            ])
            ->assertSessionHasNoErrors();

        $code = PromoCode::query()->sole();

        $this->assertSame(3, $code->award_position);
        $this->assertSame('Best 2 - Kartsport 2025, position 3: Occasional Driver ('.$drivers['Occasional']->bib.')', $code->notes);
    }

    public function test_prizes_need_an_organizer_and_early_access(): void
    {
        $this->championshipWithPromoCodes('Kartsport 2026', '2026-03-01');

        $this->actingAs(User::factory()->create())
            ->get(route('awards.prize-codes.create', $this->award))
            ->assertForbidden();

        Feature::define(LicencesAndEnrollments::class, fn () => false);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('awards.prize-codes.create', $this->award))
            ->assertNotFound();
    }

    private function championshipWithPromoCodes(string $title, string $startAt): Championship
    {
        return Championship::factory()->create(['title' => $title, 'start_at' => $startAt, 'bonus_enabled' => false, 'entitlements_enabled' => true]);
    }
}
