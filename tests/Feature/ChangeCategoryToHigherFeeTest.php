<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EntitlementMode;
use App\Models\Bonus;
use App\Models\Category;
use App\Models\Championship;
use App\Models\Entitlement;
use App\Models\Licence;
use App\Models\Participant;
use App\Models\Race;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\CreateCompetitor;
use Tests\CreateDriver;
use Tests\CreateMechanic;
use Tests\CreateVehicle;
use Tests\TestCase;

/**
 * A registration moved to a category with a higher race fee uses its Entitlement or Bonus for the new fee, and records
 * exactly what it discounted.
 */
class ChangeCategoryToHigherFeeTest extends TestCase
{
    use CreateCompetitor;
    use CreateDriver;
    use CreateMechanic;
    use CreateVehicle;
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_a_credit_covers_the_higher_fee_as_one_use(): void
    {
        [$race, $category, $dearerCategory] = $this->race($this->entitlementChampionship());
        $entitlement = Entitlement::factory()->recycle($race->championship)->create(['licence_hash' => Licence::hashNumber('D0001'), 'amount' => 2, 'remaining' => 2]);
        $participant = $this->register($race, $category);

        $this->edit($participant, $dearerCategory)->assertSessionHasNoErrors();

        $this->assertSame(1, $entitlement->fresh()->remaining);
        $this->assertSame([18000], $this->entitlementUses($participant));
        $this->assertSame(-18000, $participant->fresh()->cost->discount);
    }

    public function test_a_balance_covers_the_higher_fee_up_to_what_is_left(): void
    {
        [$race, $category, $dearerCategory] = $this->race($this->entitlementChampionship());
        $entitlement = Entitlement::factory()->recycle($race->championship)->create(['licence_hash' => Licence::hashNumber('D0001'), 'mode' => EntitlementMode::Balance, 'amount' => 15000, 'remaining' => 15000]);
        $participant = $this->register($race, $category);

        $this->edit($participant, $dearerCategory)->assertSessionHasNoErrors();

        $this->assertSame(0, $entitlement->fresh()->remaining);
        $this->assertSame([15000], $this->entitlementUses($participant));
        $this->assertSame(-15000, $participant->fresh()->cost->discount);
        $this->assertSame(3000, $participant->fresh()->cost->total());
    }

    public function test_a_paid_registration_keeps_what_it_used_and_pays_the_difference(): void
    {
        [$race, $category, $dearerCategory] = $this->race($this->entitlementChampionship());
        $entitlement = Entitlement::factory()->recycle($race->championship)->create(['licence_hash' => Licence::hashNumber('D0001'), 'mode' => EntitlementMode::Balance, 'amount' => 20000, 'remaining' => 20000]);
        $participant = $this->register($race, $category);
        $participant->confirmPayment();

        $this->edit($participant, $dearerCategory)->assertSessionHasNoErrors();

        $this->assertSame(8000, $entitlement->fresh()->remaining);
        $this->assertSame([12000], $this->entitlementUses($participant));
        $this->assertSame(-12000, $participant->fresh()->cost->discount);
        $this->assertSame(6000, $participant->fresh()->cost->total());
        $this->assertSame(0, $participant->fresh()->paidAmount());
        $this->assertSame(6000, $participant->fresh()->paymentDifference());
    }

    public function test_a_balance_bonus_covers_the_higher_fee(): void
    {
        [$race, $category, $dearerCategory] = $this->race(Championship::factory()->withBalanceBonus()->create(['bonus_enabled' => true, 'entitlements_enabled' => false]));
        $bonus = Bonus::factory()->recycle($race->championship)->create(['driver_licence' => 'D0001', 'driver_licence_hash' => hash('sha512', 'D0001'), 'amount' => 20000]);
        $participant = $this->register($race, $category);

        $this->edit($participant, $dearerCategory)->assertSessionHasNoErrors();

        $this->assertSame(2000, $bonus->fresh()->remaining);
        $this->assertSame([18000], $this->bonusUses($participant));
        $this->assertSame(-18000, $participant->fresh()->cost->discount);
    }

    public function test_a_credit_bonus_covers_the_higher_fee_as_one_use(): void
    {
        [$race, $category, $dearerCategory] = $this->race(Championship::factory()->withCredits(15000)->create(['bonus_enabled' => true, 'entitlements_enabled' => false]));
        $bonus = Bonus::factory()->recycle($race->championship)->create(['driver_licence' => 'D0001', 'driver_licence_hash' => hash('sha512', 'D0001'), 'amount' => 3]);
        $participant = $this->register($race, $category);

        $this->assertSame(-12000, $participant->fresh()->cost->discount);

        $this->edit($participant, $dearerCategory)->assertSessionHasNoErrors();

        $this->assertSame(2, $bonus->fresh()->remaining);
        $this->assertSame(-15000, $participant->fresh()->cost->discount);
        $this->assertSame(3000, $participant->fresh()->cost->total());
    }

    private function entitlementChampionship(): Championship
    {
        return Championship::factory()->create(['bonus_enabled' => false, 'entitlements_enabled' => true]);
    }

    /**
     * A race with a 120 € category and a 180 € one.
     *
     * @return array{Race, Category, Category}
     */
    private function race(Championship $championship): array
    {
        return [
            Race::factory()->recycle($championship)->create(),
            Category::factory()->recycle($championship)->withPrice(12000)->create(),
            Category::factory()->recycle($championship)->withPrice(18000)->create(),
        ];
    }

    /**
     * @return list<int>
     */
    private function entitlementUses(Participant $participant): array
    {
        return DB::table('participant_entitlement')->where('participant_id', $participant->getKey())->pluck('amount')->map(fn ($amount) => (int) $amount)->all();
    }

    /**
     * @return list<int>
     */
    private function bonusUses(Participant $participant): array
    {
        return DB::table('participant_bonus')->where('participant_id', $participant->getKey())->pluck('amount')->map(fn ($amount) => (int) $amount)->all();
    }

    private function register(Race $race, Category $category): Participant
    {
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

        $this->travelBack();

        return Participant::query()->sole();
    }

    private function edit(Participant $participant, Category $category): TestResponse
    {
        return $this->actingAs(User::factory()->organizer()->create())
            ->put(route('participants.update', $participant), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
            ]);
    }
}
