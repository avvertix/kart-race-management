<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\CalculateAwardRanking;
use App\Models\AwardRankingMode;
use App\Models\AwardType;
use App\Models\Category;
use App\Models\Championship;
use App\Models\ChampionshipAward;
use App\Models\Participant;
use App\Models\ParticipantResult;
use App\Models\Race;
use App\Models\RunResult;
use App\Models\RunType;
use App\Models\User;
use App\Models\WildcardFilter;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ChampionshipAwardControllerTest extends TestCase
{
    use FastRefreshDatabase;

    public static function markdownPodiumSizes(): array
    {
        return [
            'category award copies the first three' => [AwardType::Category, 3],
            'overall award copies the first six' => [AwardType::Overall, 6],
        ];
    }

    public function test_listing_awards_requires_login(): void
    {
        $championship = Championship::factory()->create();

        $response = $this->get(route('championships.awards.index', $championship));

        $response->assertRedirectToRoute('login');
    }

    public function test_awards_can_be_listed(): void
    {
        $user = User::factory()->racemanager()->create();

        $championship = Championship::factory()->create();

        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        ChampionshipAward::factory()->count(2)->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('championships.awards.index', $championship));

        $response->assertSuccessful();
        $response->assertViewIs('award.index');
        $response->assertViewHas('awards');
    }

    public function test_creating_award_requires_organizer_level(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('championships.awards.create', $championship));

        $response->assertForbidden();
    }

    public function test_create_category_award_form_shown(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        Category::factory()->create(['championship_id' => $championship->getKey()]);
        Race::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->get(route('championships.awards.create', ['championship' => $championship, 'type' => 'category']));

        $response->assertSuccessful();
        $response->assertViewIs('award.create');
        $response->assertViewHas('type', AwardType::Category);
        $response->assertViewHas('categories');
        $response->assertViewHas('races');
    }

    public function test_create_overall_award_form_shown(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        Category::factory()->count(2)->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->get(route('championships.awards.create', ['championship' => $championship, 'type' => 'overall']));

        $response->assertSuccessful();
        $response->assertViewIs('award.create');
        $response->assertViewHas('type', AwardType::Overall);
        $response->assertViewHas('categories');
    }

    public function test_category_award_created(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'Mini Championship',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'all',
                'wildcard_filter' => 'all',
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);
        $response->assertSessionHas('flash.banner', 'Award created.');

        $award = ChampionshipAward::first();
        $this->assertInstanceOf(ChampionshipAward::class, $award);
        $this->assertEquals('Mini Championship', $award->name);
        $this->assertEquals(AwardType::Category, $award->type);
        $this->assertEquals(AwardRankingMode::All, $award->ranking_mode);
        $this->assertEquals($category->getKey(), $award->category_id);
    }

    public function test_category_award_created_with_best_n(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'Best 5 races',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'best_n',
                'best_n' => 5,
                'wildcard_filter' => 'all',
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);

        $award = ChampionshipAward::first();
        $this->assertEquals(AwardRankingMode::BestN, $award->ranking_mode);
        $this->assertEquals(5, $award->best_n);
        $this->assertFalse($award->best_n_is_minimum);
    }

    public function test_category_award_created_with_best_n_as_minimum_races(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $this
            ->actingAs($user)
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'At least 5 races',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'best_n',
                'best_n' => 5,
                'best_n_is_minimum' => '1',
                'wildcard_filter' => 'all',
            ])
            ->assertRedirectToRoute('championships.awards.index', $championship);

        $this->assertTrue(ChampionshipAward::first()->requiresMinimumRaces());
    }

    public function test_best_n_as_minimum_races_ignored_for_other_ranking_modes(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $this
            ->actingAs($user)
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'All races',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'all',
                'best_n_is_minimum' => '1',
                'wildcard_filter' => 'all',
            ])
            ->assertRedirectToRoute('championships.awards.index', $championship);

        $this->assertFalse(ChampionshipAward::first()->best_n_is_minimum);
    }

    public function test_category_award_created_with_specific_races(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race1 = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $race2 = Race::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'Selected races',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'specific',
                'race_ids' => [$race1->getKey(), $race2->getKey()],
                'wildcard_filter' => 'all',
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);

        $award = ChampionshipAward::first();
        $this->assertEquals(AwardRankingMode::SpecificRaces, $award->ranking_mode);
        $this->assertCount(2, $award->races);
    }

    public function test_overall_award_created(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $cat1 = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $cat2 = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'overall',
                'name' => 'Overall Championship',
                'category_ids' => [$cat1->getKey(), $cat2->getKey()],
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);

        $award = ChampionshipAward::first();
        $this->assertEquals(AwardType::Overall, $award->type);
        $this->assertNull($award->category_id);
        $this->assertCount(2, $award->categories);
    }

    public function test_overall_award_created_with_specific_races(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $cat1 = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $cat2 = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race1 = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $race2 = Race::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'overall',
                'name' => 'Overall Championship',
                'category_ids' => [$cat1->getKey(), $cat2->getKey()],
                'ranking_mode' => 'specific',
                'race_ids' => [$race1->getKey(), $race2->getKey()],
                'wildcard_filter' => 'all',
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);

        $award = ChampionshipAward::first();
        $this->assertEquals(AwardType::Overall, $award->type);
        $this->assertEquals(AwardRankingMode::SpecificRaces, $award->ranking_mode);
        $this->assertCount(2, $award->races);
    }

    public function test_day_award_created_for_a_single_race(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $cat1 = Category::factory()->recycle($championship)->create();
        $cat2 = Category::factory()->recycle($championship)->create();
        $race = Race::factory()->recycle($championship)->create();

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'day',
                'name' => 'Mini',
                'category_ids' => [$cat1->getKey(), $cat2->getKey()],
                'race_ids' => [$race->getKey()],
                'ranking_mode' => 'best_n',
                'best_n' => 3,
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);

        $award = ChampionshipAward::first();
        $this->assertEquals(AwardType::Day, $award->type);
        $this->assertEquals(AwardRankingMode::SpecificRaces, $award->ranking_mode);
        $this->assertNull($award->best_n);
        $this->assertCount(2, $award->categories);
        $this->assertTrue($award->races->first()->is($race));
    }

    public function test_day_award_requires_exactly_one_race(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->recycle($championship)->create();
        $races = Race::factory()->count(2)->recycle($championship)->create();

        foreach ([[], $races->modelKeys()] as $raceIds) {
            $response = $this
                ->actingAs($user)
                ->from(route('championships.awards.create', $championship))
                ->post(route('championships.awards.store', $championship), [
                    'type' => 'day',
                    'name' => 'Mini',
                    'category_ids' => [$category->getKey()],
                    'race_ids' => $raceIds,
                ]);

            $response->assertSessionHasErrors('race_ids');
        }

        $this->assertDatabaseCount('championship_awards', 0);
    }

    public function test_day_award_requires_categories(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $race = Race::factory()->recycle($championship)->create();

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'day',
                'name' => 'Mini',
                'category_ids' => [],
                'race_ids' => [$race->getKey()],
            ]);

        $response->assertSessionHasErrors('category_ids');
    }

    public function test_day_award_show_and_breakdown_explain_how_ties_were_resolved(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->recycle($championship)->create();
        $race = Race::factory()->recycle($championship)->create();
        $winner = Participant::factory()->recycle($championship)->recycle($race)->category($category)->create(['bib' => 11, 'first_name' => 'Winner']);
        $runnerUp = Participant::factory()->recycle($championship)->recycle($race)->category($category)->create(['bib' => 22, 'first_name' => 'Runner']);

        $race1 = RunResult::factory()->recycle($race)->create(['run_type' => RunType::RACE_1]);
        ParticipantResult::factory()->forParticipant($winner)->create(['run_result_id' => $race1->getKey(), 'points' => 10, 'best_lap_time' => '48.040']);
        ParticipantResult::factory()->forParticipant($runnerUp)->create(['run_result_id' => $race1->getKey(), 'points' => 10, 'best_lap_time' => '48.227']);

        $award = ChampionshipAward::factory()->dayAward()->recycle($championship)->create();
        $award->categories()->sync([$category->getKey()]);
        $award->races()->sync([$race->getKey()]);

        $this
            ->actingAs($user)
            ->get(route('awards.show', $award))
            ->assertSuccessful()
            ->assertSeeInOrder(['Ahead of 22 Runner', 'Race 1 best lap', '48.040', '48.227']);

        $this
            ->actingAs($user)
            ->get(route('awards.participants.breakdown', ['award' => $award, 'participant' => $runnerUp]))
            ->assertSuccessful()
            ->assertSeeInOrder(['Behind 11 Winner', 'Race 1 best lap', '48.227', '48.040']);

        $this
            ->actingAs($user)
            ->get(route('awards.show', ['award' => $award, 'format' => 'pdf']))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_overall_award_requires_categories(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'overall',
                'name' => 'Overall',
                'category_ids' => [],
            ]);

        $response->assertSessionHasErrors('category_ids');
    }

    public function test_award_show_page(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award));

        $response->assertSuccessful();
        $response->assertViewIs('award.show');
        $response->assertViewHas('award');
        $response->assertViewHas('ranking');
    }

    public function test_award_show_page_only_lists_selected_races_for_specific_races_mode(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race1 = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $race2 = Race::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->specificRaces()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $award->races()->sync([$race1->getKey()]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award));

        $response->assertSuccessful();
        $races = $response->viewData('races');
        $this->assertCount(1, $races);
        $this->assertTrue($races->contains('id', $race1->getKey()));
        $this->assertFalse($races->contains('id', $race2->getKey()));
    }

    public function test_award_breakdown_page_shows_run_level_details(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race = Race::factory()->create(['championship_id' => $championship->getKey()]);

        $runResult = RunResult::factory()->published()->create([
            'race_id' => $race->getKey(),
            'title' => 'Final',
        ]);

        $participant = Participant::factory()->create([
            'championship_id' => $championship->getKey(),
            'race_id' => $race->getKey(),
            'bib' => 10,
        ]);

        ParticipantResult::factory()->forParticipant($participant)->create([
            'run_result_id' => $runResult->getKey(),
            'category_id' => $category->getKey(),
            'points' => 25,
        ]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.participants.breakdown', ['award' => $award, 'participant' => $participant]));

        $response->assertSuccessful();
        $response->assertViewIs('award.breakdown');
        $response->assertSee('Final');
        $response->assertSee('25');

        $breakdown = $response->viewData('breakdown');
        $this->assertEquals(25.0, $breakdown['total_points']);
    }

    public function test_award_breakdown_requires_login(): void
    {
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $participant = Participant::factory()->create([
            'championship_id' => $championship->getKey(),
        ]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this->get(route('awards.participants.breakdown', ['award' => $award, 'participant' => $participant]));

        $response->assertRedirectToRoute('login');
    }

    public function test_award_show_page_links_to_participant_breakdown(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $runResult = RunResult::factory()->published()->create(['race_id' => $race->getKey()]);

        $participant = Participant::factory()->create([
            'championship_id' => $championship->getKey(),
            'race_id' => $race->getKey(),
            'bib' => 10,
        ]);

        ParticipantResult::factory()->forParticipant($participant)->create([
            'run_result_id' => $runResult->getKey(),
            'category_id' => $category->getKey(),
            'points' => 25,
        ]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award));

        $response->assertSuccessful();
        $response->assertSee(route('awards.participants.breakdown', ['award' => $award, 'participant' => $participant]));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('markdownPodiumSizes')]
    public function test_award_show_page_offers_top_results_as_markdown(AwardType $type, int $expectedEntries): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $runResult = RunResult::factory()->published()->create([
            'race_id' => Race::factory()->create(['championship_id' => $championship->getKey()])->getKey(),
        ]);

        foreach (range(1, 7) as $position) {
            ParticipantResult::factory()
                ->forParticipant(Participant::factory()->create(['championship_id' => $championship->getKey(), 'last_name' => "Driver{$position}"]))
                ->create([
                    'run_result_id' => $runResult->getKey(),
                    'category_id' => $category->getKey(),
                    'points' => 100 - $position,
                ]);
        }

        $award = $type === AwardType::Category
            ? ChampionshipAward::factory()->categoryAward($category)->create(['championship_id' => $championship->getKey()])
            : ChampionshipAward::factory()->overallAward()->create(['championship_id' => $championship->getKey()]);
        $award->categories()->sync([$category->getKey()]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award))
            ->assertSuccessful()
            ->assertSee('Copy as Markdown');

        $response->assertSee("{$expectedEntries}. **", false);
        $response->assertDontSee(($expectedEntries + 1).'. **', false);
    }

    public function test_award_show_page_displays_races_participated_for_best_n_mode(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $race1 = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $race2 = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $race3 = Race::factory()->create(['championship_id' => $championship->getKey()]);

        $runResult1 = RunResult::factory()->published()->create(['race_id' => $race1->getKey()]);
        $runResult2 = RunResult::factory()->published()->create(['race_id' => $race2->getKey()]);
        $runResult3 = RunResult::factory()->published()->create(['race_id' => $race3->getKey()]);

        $participant = Participant::factory()->create([
            'championship_id' => $championship->getKey(),
            'race_id' => $race1->getKey(),
            'bib' => 10,
        ]);

        foreach ([$runResult1, $runResult2, $runResult3] as $runResult) {
            ParticipantResult::factory()->forParticipant($participant)->create([
                'run_result_id' => $runResult->getKey(),
                'category_id' => $category->getKey(),
                'points' => 10,
            ]);
        }

        $award = ChampionshipAward::factory()->bestN(2)->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award));

        $response->assertSuccessful();
        $response->assertSee('3 races');
    }

    public function test_award_show_page_groups_drivers_below_minimum_races_under_a_heading(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $runResults = collect(range(1, 2))->map(fn () => RunResult::factory()->published()->create([
            'race_id' => Race::factory()->create(['championship_id' => $championship->getKey()])->getKey(),
        ]));

        $regular = Participant::factory()->create(['championship_id' => $championship->getKey(), 'last_name' => 'Regular']);
        $occasional = Participant::factory()->create(['championship_id' => $championship->getKey(), 'last_name' => 'Occasional']);

        foreach ([[$regular, $runResults], [$occasional, $runResults->take(1)]] as [$participant, $participantRunResults]) {
            foreach ($participantRunResults as $runResult) {
                ParticipantResult::factory()->forParticipant($participant)->create([
                    'run_result_id' => $runResult->getKey(),
                    'category_id' => $category->getKey(),
                    'points' => 10,
                ]);
            }
        }

        $award = ChampionshipAward::factory()->bestNAsMinimum(2)->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
            'published_at' => now(),
        ]);

        $this
            ->actingAs($user)
            ->get(route('awards.show', $award))
            ->assertSuccessful()
            ->assertSeeInOrder(['Regular', 'Less than 2 races', 'Occasional']);

        $this
            ->get(route('public.awards.show', $award))
            ->assertSuccessful()
            ->assertSeeInOrder(['Regular', 'Less than 2 races', 'Occasional']);
    }

    public function test_award_can_be_printed_as_pdf_with_award_type_and_category_in_the_page_header(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey(), 'name' => 'Mini 60']);

        $runResults = collect(range(1, 2))->map(fn () => RunResult::factory()->create([
            'race_id' => Race::factory()->create(['championship_id' => $championship->getKey()])->getKey(),
        ]));

        $regular = Participant::factory()->create(['championship_id' => $championship->getKey(), 'last_name' => 'Regular']);
        $occasional = Participant::factory()->create(['championship_id' => $championship->getKey(), 'last_name' => 'Occasional']);

        foreach ([[$regular, $runResults], [$occasional, $runResults->take(1)]] as [$participant, $participantRunResults]) {
            foreach ($participantRunResults as $runResult) {
                ParticipantResult::factory()->forParticipant($participant)->create([
                    'run_result_id' => $runResult->getKey(),
                    'category_id' => $category->getKey(),
                    'points' => 10,
                ]);
            }
        }

        $award = ChampionshipAward::factory()->bestNAsMinimum(2)->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
            'name' => 'Mini trophy',
        ]);

        $this
            ->actingAs($user)
            ->get(route('awards.show', ['award' => $award, 'format' => 'pdf']))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/pdf');

        $this
            ->view('award.show-pdf', [
                'championship' => $championship,
                'award' => $award,
                'ranking' => app(CalculateAwardRanking::class)($award, publishedOnly: false),
                'races' => $championship->races()->orderBy('event_start_at')->get(),
            ])
            ->assertSeeInOrder(['<header>', 'Category', 'Mini trophy', 'Mini 60', '</header>'], escape: false)
            ->assertSeeInOrder(['Regular', 'Less than 2 races', 'Occasional']);
    }

    public function test_award_pdf_requires_login(): void
    {
        $award = ChampionshipAward::factory()->create();

        $this
            ->get(route('awards.show', ['award' => $award, 'format' => 'pdf']))
            ->assertRedirect(route('login'));
    }

    public function test_award_show_page_does_not_display_races_participated_for_all_races_mode(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);
        $race = Race::factory()->create(['championship_id' => $championship->getKey()]);
        $runResult = RunResult::factory()->published()->create(['race_id' => $race->getKey()]);

        $participant = Participant::factory()->create([
            'championship_id' => $championship->getKey(),
            'race_id' => $race->getKey(),
            'bib' => 10,
        ]);

        ParticipantResult::factory()->forParticipant($participant)->create([
            'run_result_id' => $runResult->getKey(),
            'category_id' => $category->getKey(),
            'points' => 10,
        ]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.show', $award));

        $response->assertSuccessful();
        $response->assertDontSee('1 race');
    }

    public function test_award_is_private_by_default(): void
    {
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $this->assertFalse($award->isPublished());
    }

    public function test_organizer_can_toggle_award_publish_status(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('awards.show', $award))
            ->post(route('awards.toggle-publish', $award));

        $response->assertRedirect(route('awards.show', $award));
        $this->assertTrue($award->fresh()->isPublished());

        $response = $this
            ->actingAs($user)
            ->from(route('awards.show', $award))
            ->post(route('awards.toggle-publish', $award));

        $this->assertFalse($award->fresh()->isPublished());
    }

    public function test_racemanager_cannot_toggle_award_publish_status(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('awards.toggle-publish', $award));

        $response->assertForbidden();
        $this->assertFalse($award->fresh()->isPublished());
    }

    public function test_award_edit_form_shown(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('awards.edit', $award));

        $response->assertSuccessful();
        $response->assertViewIs('award.edit');
        $response->assertViewHas('award');
    }

    public function test_award_updated(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
            'name' => 'Old Name',
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('awards.edit', $award))
            ->put(route('awards.update', $award), [
                'type' => 'category',
                'name' => 'Updated Name',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'all',
                'wildcard_filter' => 'exclude',
            ]);

        $response->assertRedirectToRoute('championships.awards.index', $championship);
        $response->assertSessionHas('flash.banner', 'Award updated.');

        $award->refresh();
        $this->assertEquals('Updated Name', $award->name);
        $this->assertEquals(WildcardFilter::ExcludeWildcards, $award->wildcard_filter);
    }

    public function test_award_deleted(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->delete(route('awards.destroy', $award));

        $response->assertRedirectToRoute('championships.awards.index', $championship);
        $response->assertSessionHas('flash.banner', 'Award deleted.');

        $this->assertDatabaseMissing('championship_awards', ['id' => $award->getKey()]);
    }

    public function test_deleting_award_requires_organizer_level(): void
    {
        $user = User::factory()->racemanager()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $award = ChampionshipAward::factory()->create([
            'championship_id' => $championship->getKey(),
            'category_id' => $category->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->delete(route('awards.destroy', $award));

        $response->assertForbidden();
    }

    public function test_category_award_requires_category_id(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'Test',
                'ranking_mode' => 'all',
            ]);

        $response->assertSessionHasErrors('category_id');
    }

    public function test_best_n_requires_value(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->create(['championship_id' => $championship->getKey()]);

        $response = $this
            ->actingAs($user)
            ->from(route('championships.awards.create', $championship))
            ->post(route('championships.awards.store', $championship), [
                'type' => 'category',
                'name' => 'Test',
                'category_id' => $category->getKey(),
                'ranking_mode' => 'best_n',
            ]);

        $response->assertSessionHasErrors('best_n');
    }
}
