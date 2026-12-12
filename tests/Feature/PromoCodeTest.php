<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\PromoCodes\ClaimPromoCode;
use App\Actions\PromoCodes\IssuePromoCode;
use App\Enums\EntitlementMode;
use App\Enums\PromoCodeStatus;
use App\Features\LicencesAndEnrollments;
use App\Models\Championship;
use App\Models\PromoCode;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Laravel\Pennant\Feature;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class PromoCodeTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    public function test_the_organizer_issues_a_random_code(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.create', $championship))
            ->assertSuccessful()
            ->assertDontSee('name="count"', false);

        $response = $this->actingAs($organizer)
            ->post(route('championships.promo-codes.store', $championship), [
                'mode' => EntitlementMode::Credit->value,
                'amount' => '2',
            ]);

        $code = $championship->promoCodes()->sole();

        $response->assertRedirect(route('championships.promo-codes.show', [$championship, $code]));

        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', $code->code);
        $this->assertSame(PromoCodeStatus::Unclaimed, $code->status);
        $this->assertSame(EntitlementMode::Credit, $code->mode);
        $this->assertSame(2, $code->amount);
        $this->assertTrue($code->createdBy->is($organizer));

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', $championship))
            ->assertSee($code->code)
            ->assertSee(PromoCodeStatus::Unclaimed->label());
    }

    public function test_a_custom_code_is_case_insensitive_and_unique_across_the_platform(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->post(route('championships.promo-codes.store', $championship), [
                'mode' => EntitlementMode::Balance->value,
                'amount' => '50.00',
                'code' => 'winter-26',
            ])
            ->assertSessionHasNoErrors();

        $code = PromoCode::query()->sole();

        $this->assertSame('WINTER-26', $code->code);
        $this->assertSame(5000, $code->amount);
        $this->assertTrue(PromoCode::findByCode(' Winter-26 ')->is($code));

        $this->actingAs($organizer)
            ->post(route('championships.promo-codes.store', $this->championship()), [
                'mode' => EntitlementMode::Credit->value,
                'amount' => '1',
                'code' => 'WINTER-26',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_the_public_page_shows_the_code_without_personal_data(): void
    {
        $championship = $this->championship(['title' => 'Promo championship']);
        $code = app(IssuePromoCode::class)($championship, User::factory()->organizer()->create(), EntitlementMode::Credit, 2);

        $this->get(route('public.promo-codes.show', $code))
            ->assertSuccessful()
            ->assertSee($code->code)
            ->assertSee('Promo championship')
            ->assertSee(trans_choice(':count race fee|:count race fees', 2, ['count' => 2]))
            ->assertSee('<svg', false);

        $claimer = User::factory()->create(['name' => 'Claiming Person', 'email' => 'claimer@example.com']);
        $claimed = PromoCode::factory()->claimed()->recycle($championship)->create(['claimed_by_user_id' => $claimer->getKey()]);

        $this->get(route('public.promo-codes.show', $claimed))
            ->assertSuccessful()
            ->assertSee(PromoCodeStatus::Claimed->label())
            ->assertDontSee('Claiming Person')
            ->assertDontSee('claimer@example.com');
    }

    public function test_notes_explain_why_codes_were_issued_only_to_organizers(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->post(route('championships.promo-codes.store', $championship), [
                'mode' => EntitlementMode::Credit->value,
                'amount' => '1',
                'notes' => ' Prize for the 2026 overall award ',
            ])
            ->assertSessionHasNoErrors();

        $code = $championship->promoCodes()->sole();

        $this->assertSame('Prize for the 2026 overall award', $code->notes);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', $championship))
            ->assertSee('Prize for the 2026 overall award');

        $this->get(route('public.promo-codes.show', $code))
            ->assertSuccessful()
            ->assertDontSee('Prize for the 2026 overall award');
    }

    public function test_the_promo_codes_tab_replaces_the_bonus_tab_when_entitlements_are_enabled(): void
    {
        $organizer = User::factory()->organizer()->create();
        $withEntitlements = $this->championship();

        $this->actingAs($organizer)
            ->get(route('championships.show', $withEntitlements))
            ->assertSee(route('championships.promo-codes.index', $withEntitlements))
            ->assertDontSee(route('championships.bonuses.index', $withEntitlements));

        $withBonuses = Championship::factory()->create();

        $this->actingAs($organizer)
            ->get(route('championships.show', $withBonuses))
            ->assertSee(route('championships.bonuses.index', $withBonuses))
            ->assertDontSee(route('championships.promo-codes.index', $withBonuses));
    }

    public function test_the_listing_is_sorted_by_creation_date_newest_first_by_default(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $oldest = PromoCode::factory()->recycle($championship)->create(['created_at' => now()->subDays(2)]);
        $newest = PromoCode::factory()->recycle($championship)->create(['created_at' => now()]);
        $middle = PromoCode::factory()->recycle($championship)->create(['created_at' => now()->subDay()]);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', $championship))
            ->assertSeeInOrder([$newest->code, $middle->code, $oldest->code])
            ->assertSee(route('championships.promo-codes.index', ['championship' => $championship, 'direction' => 'asc']));

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 'direction' => 'asc']))
            ->assertSeeInOrder([$oldest->code, $middle->code, $newest->code])
            ->assertSee(route('championships.promo-codes.index', ['championship' => $championship, 'direction' => 'desc']));

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 'direction' => 'sideways']))
            ->assertSeeInOrder([$newest->code, $middle->code, $oldest->code]);
    }

    public function test_the_listing_searches_codes_and_notes(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $byCode = PromoCode::factory()->recycle($championship)->create(['code' => 'SPRING-26', 'notes' => null]);
        $byNotes = PromoCode::factory()->recycle($championship)->create(['notes' => 'KZ2 - Kartsport 2025, position 1: Alice Smith (10)']);
        $other = PromoCode::factory()->recycle($championship)->create(['notes' => 'Promotion for 100% new drivers']);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 's' => 'spring']))
            ->assertSee($byCode->code)
            ->assertDontSee($byNotes->code)
            ->assertDontSee($other->code);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 's' => 'alice smith', 'direction' => 'asc']))
            ->assertSee($byNotes->code)
            ->assertDontSee($byCode->code)
            ->assertDontSee($other->code)
            ->assertSee(route('championships.promo-codes.index', ['championship' => $championship, 'direction' => 'desc', 's' => 'alice smith']));

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 's' => '0%']))
            ->assertSee($other->code)
            ->assertDontSee($byCode->code)
            ->assertDontSee($byNotes->code);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 's' => 'nobody']))
            ->assertSee(__('No promo codes match the search.'));
    }

    public function test_random_codes_avoid_ambiguous_characters(): void
    {
        foreach (range(1, 500) as $attempt) {
            $this->assertDoesNotMatchRegularExpression('/[0O1I]/', PromoCode::randomCode());
        }
    }

    public function test_credits_are_whole_race_fees(): void
    {
        $this->actingAs(User::factory()->organizer()->create())
            ->post(route('championships.promo-codes.store', $this->championship()), [
                'mode' => EntitlementMode::Credit->value,
                'amount' => '1.5',
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_a_revoked_code_says_so(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $code = PromoCode::factory()->recycle($championship)->create();
        $claimed = PromoCode::factory()->claimed()->recycle($championship)->create();

        $this->actingAs($organizer)
            ->delete(route('promo-codes.destroy', $code))
            ->assertRedirect(route('championships.promo-codes.index', $championship));

        $this->assertSame(PromoCodeStatus::Revoked, $code->fresh()->status);

        $this->get(route('public.promo-codes.show', $code))
            ->assertSee(__('This code was revoked and can no longer be claimed.'));

        $this->actingAs($organizer)
            ->delete(route('promo-codes.destroy', $claimed))
            ->assertForbidden();
    }

    public function test_a_revoked_code_can_be_restored_after_confirming_the_revoke(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $code = PromoCode::factory()->recycle($championship)->create();

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', $championship))
            ->assertSee('return confirm(', false)
            ->assertDontSee(route('promo-codes.restore', $code));

        $this->actingAs($organizer)
            ->post(route('promo-codes.restore', $code))
            ->assertForbidden();

        $this->actingAs($organizer)->delete(route('promo-codes.destroy', $code));

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', $championship))
            ->assertSee(route('promo-codes.restore', $code));

        $this->actingAs($organizer)
            ->post(route('promo-codes.restore', $code))
            ->assertRedirect(route('championships.promo-codes.index', $championship));

        $this->assertSame(PromoCodeStatus::Unclaimed, $code->fresh()->status);

        $this->actingAs(User::factory()->create())
            ->delete(route('promo-codes.destroy', $code))
            ->assertForbidden();
    }

    public function test_the_organizer_page_shows_who_claimed_the_code_and_why_it_was_issued(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create(['name' => 'Issuing Organizer']);
        $claimer = User::factory()->create(['name' => 'Claiming Person']);
        $code = PromoCode::factory()->recycle($championship)->create(['notes' => 'Overall award, 1st place', 'created_by' => $organizer->getKey()]);

        app(ClaimPromoCode::class)($code, hash('sha512', 'L12345'), user: $claimer);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.show', [$championship, $code]))
            ->assertSuccessful()
            ->assertSee($code->code)
            ->assertSee('Overall award, 1st place')
            ->assertSee('Issuing Organizer')
            ->assertSee('Claiming Person')
            ->assertSee(route('public.promo-codes.show', $code))
            ->assertSee('<svg', false);

        $this->actingAs(User::factory()->create())
            ->get(route('championships.promo-codes.show', [$championship, $code]))
            ->assertForbidden();

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.show', [$this->championship(), $code]))
            ->assertNotFound();
    }

    public function test_the_organizer_downloads_the_qr_code_as_png_and_svg(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $code = PromoCode::factory()->recycle($championship)->create(['code' => 'PRIZE-26']);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.show', [$championship, $code]))
            ->assertSee(route('championships.promo-codes.qr-code', [$championship, $code, 'png']))
            ->assertSee(route('championships.promo-codes.qr-code', [$championship, $code, 'svg']));

        $png = $this->actingAs($organizer)
            ->get(route('championships.promo-codes.qr-code', [$championship, $code, 'png']))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'image/png')
            ->assertDownload('promo-code-PRIZE-26.png');

        $this->assertStringStartsWith("\x89PNG", $png->getContent());

        $svg = $this->actingAs($organizer)
            ->get(route('championships.promo-codes.qr-code', [$championship, $code, 'svg']))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertDownload('promo-code-PRIZE-26.svg');

        $this->assertStringContainsString('<svg', $svg->getContent());

        $this->actingAs($organizer)
            ->get("/championships/{$championship->uuid}/promo-codes/{$code->ulid}/qr-code.gif")
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->get(route('championships.promo-codes.qr-code', [$championship, $code, 'png']))
            ->assertForbidden();
    }

    public function test_the_organizer_prints_one_code_from_its_page(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $code = PromoCode::factory()->recycle($championship)->create(['code' => 'PRIZE-26']);
        $printRoute = route('championships.promo-codes.print', ['championship' => $championship, 'codes' => [$code->ulid]]);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.show', [$championship, $code]))
            ->assertSee($printRoute);

        $pdf = $this->actingAs($organizer)
            ->get($printRoute)
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=promo-code-PRIZE-26.pdf');

        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs(User::factory()->create())
            ->get($printRoute)
            ->assertForbidden();
    }

    public function test_the_organizer_prints_the_selected_codes_or_all_those_matching_the_search(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $first = PromoCode::factory()->recycle($championship)->create(['notes' => 'Overall award']);
        $second = PromoCode::factory()->recycle($championship)->create(['notes' => 'Overall award']);
        $other = PromoCode::factory()->recycle($championship)->create(['notes' => 'Promotion']);
        $elsewhere = PromoCode::factory()->recycle($this->championship())->create();

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.index', ['championship' => $championship, 's' => 'overall']))
            ->assertSee(route('championships.promo-codes.print', $championship), false)
            ->assertSee(route('championships.promo-codes.print', ['championship' => $championship, 's' => 'overall']), false)
            ->assertSee('value="'.$first->ulid.'"', false);

        $printed = fn (array $codes) => Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(fn (string $view, array $data) => $view === 'prints.promo-codes' && $data['promoCodes']->modelKeys() === array_map(fn (PromoCode $code) => $code->getKey(), $codes))
            ->andReturnSelf();
        Pdf::shouldReceive('setPaper')->andReturnSelf();
        Pdf::shouldReceive('addInfo')->andReturnSelf();
        Pdf::shouldReceive('stream')->andReturn(response('pdf'));

        $printed([$first, $other]);
        $printed([$second, $first]);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.print', ['championship' => $championship, 'codes' => [$first->ulid, $other->ulid, $elsewhere->ulid], 'direction' => 'asc']))
            ->assertSuccessful();

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.print', ['championship' => $championship, 's' => 'overall']))
            ->assertSuccessful();
    }

    public function test_the_organizer_edits_the_notes_of_a_code(): void
    {
        $championship = $this->championship();
        $organizer = User::factory()->organizer()->create();
        $code = PromoCode::factory()->claimed()->recycle($championship)->create(['notes' => 'Old reason']);

        $this->actingAs($organizer)
            ->get(route('championships.promo-codes.edit', [$championship, $code]))
            ->assertSuccessful()
            ->assertSee('Old reason');

        $this->actingAs($organizer)
            ->put(route('championships.promo-codes.update', [$championship, $code]), ['notes' => 'Day award, race 3'])
            ->assertRedirect(route('championships.promo-codes.show', [$championship, $code]));

        $this->assertSame('Day award, race 3', $code->fresh()->notes);

        $this->actingAs($organizer)
            ->put(route('championships.promo-codes.update', [$championship, $code]), ['notes' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($code->fresh()->notes);

        $this->actingAs(User::factory()->create())
            ->put(route('championships.promo-codes.update', [$championship, $code]), ['notes' => 'Hijacked'])
            ->assertForbidden();
    }

    public function test_codes_need_entitlements_and_an_organizer(): void
    {
        $championship = Championship::factory()->create();

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.promo-codes.index', $championship))
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->get(route('championships.promo-codes.index', $this->championship()))
            ->assertForbidden();

        Feature::define(LicencesAndEnrollments::class, fn () => false);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('championships.promo-codes.index', $this->championship()))
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function championship(array $attributes = []): Championship
    {
        return Championship::factory()->create(['bonus_enabled' => false, 'entitlements_enabled' => true, ...$attributes]);
    }
}
