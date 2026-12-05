<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\LinkParticipantResults;
use App\Models\Category;
use App\Models\Championship;
use App\Models\ChampionshipAward;
use App\Models\Participant;
use App\Models\ParticipantResult;
use App\Models\Race;
use App\Models\RunResult;
use App\Models\RunType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ResultRaceControllerTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_index_requires_authentication(): void
    {
        $race = Race::factory()->create();

        $response = $this->get(route('races.results.index', $race));

        $response->assertRedirectToRoute('login');
    }

    public function test_index_shows_run_results(): void
    {
        $user = User::factory()->admin()->create();

        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        ParticipantResult::factory()->count(3)->create([
            'run_result_id' => $runResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('races.results.index', $race));

        $response->assertSuccessful();
        $response->assertViewHas('runResults');

        $runResults = $response->viewData('runResults');
        $this->assertEquals(1, $runResults->count()); // one run_type group
        $this->assertEquals(3, $runResults->first()->first()->participant_results_count);
    }

    public function test_index_shows_day_award_ranking_for_the_race(): void
    {
        $user = User::factory()->admin()->create();
        $championship = Championship::factory()->create();
        $category = Category::factory()->recycle($championship)->create();
        $race = Race::factory()->recycle($championship)->create();
        $otherRace = Race::factory()->recycle($championship)->create();

        $participant = Participant::factory()->recycle($championship)->recycle($race)->category($category)->create();
        $runResult = RunResult::factory()->recycle($race)->create(['run_type' => RunType::RACE_1]);
        ParticipantResult::factory()->forParticipant($participant)->create([
            'run_result_id' => $runResult->getKey(),
            'points' => 25,
        ]);

        $dayAward = ChampionshipAward::factory()->dayAward()->recycle($championship)->create(['name' => 'Mini day']);
        $dayAward->categories()->sync([$category->getKey()]);
        $dayAward->races()->sync([$race->getKey()]);

        $otherDayAward = ChampionshipAward::factory()->dayAward()->recycle($championship)->create(['name' => 'Other day']);
        $otherDayAward->categories()->sync([$category->getKey()]);
        $otherDayAward->races()->sync([$otherRace->getKey()]);

        $response = $this
            ->actingAs($user)
            ->get(route('races.results.index', $race));

        $response->assertSuccessful();
        $response->assertSee('Mini day');
        $response->assertDontSee('Other day');

        $dayAwards = $response->viewData('dayAwards');
        $this->assertCount(1, $dayAwards);
        $this->assertEquals(26.0, $dayAwards->first()['ranking']->first()['total_points']);
    }

    public function test_create_page_loads(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('races.results.create', $race));

        $response->assertSuccessful();
        $response->assertViewHas('race', $race);
    }

    public function test_store_with_valid_xml_creates_records(): void
    {
        Storage::fake('race-results');

        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $xmlFile = new UploadedFile(
            path: base_path('tests/fixtures/race-1-results.xml'),
            originalName: '3 - GARA 1   RACE 1 - results.xml',
            test: true,
        );

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.store', $race), [
                'files' => [$xmlFile],
            ]);

        $response->assertRedirect(route('races.results.index', $race));
        $response->assertSessionHas('flash.banner');

        $this->assertDatabaseCount('run_results', 1);
        $this->assertDatabaseHas('run_results', [
            'race_id' => $race->getKey(),
        ]);
        $this->assertDatabaseCount('participant_results', 10);
    }

    public function test_store_with_multiple_xml_files(): void
    {
        Storage::fake('race-results');

        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $raceFile = new UploadedFile(
            path: base_path('tests/fixtures/race-1-results.xml'),
            originalName: '3 - GARA 1   RACE 1 - results.xml',
            test: true,
        );

        $qualifyingFile = new UploadedFile(
            path: base_path('tests/fixtures/qualifying-results.xml'),
            originalName: '1 - QUALIFICHE   QUALIFYING - results.xml',
            test: true,
        );

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.store', $race), [
                'files' => [$raceFile, $qualifyingFile],
            ]);

        $response->assertRedirect(route('races.results.index', $race));

        $this->assertDatabaseCount('run_results', 2);
    }

    public function test_store_rejects_non_xml_files(): void
    {
        Storage::fake('race-results');

        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.store', $race), [
                'files' => [UploadedFile::fake()->create('results.txt', 100)],
            ]);

        $response->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('run_results', 0);
    }

    public function test_store_rejects_missing_files(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.store', $race), [
                'files' => [],
            ]);

        $response->assertSessionHasErrors('files');
    }

    public function test_show_displays_participant_results(): void
    {
        $user = User::factory()->admin()->create();

        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        ParticipantResult::factory()->count(5)->create([
            'run_result_id' => $runResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('results.show', $runResult));

        $response->assertSuccessful();
        $response->assertViewHas('runResult');
        $response->assertViewHas('participantResults');

        $participantResults = $response->viewData('participantResults');
        $this->assertEquals(5, $participantResults->count());
    }

    public function test_show_can_download_pdf(): void
    {
        $user = User::factory()->admin()->create();

        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        ParticipantResult::factory()->count(3)->create([
            'run_result_id' => $runResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('results.show', ['result' => $runResult, 'format' => 'pdf']));

        $response->assertSuccessful();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_destroy_removes_records_and_file(): void
    {
        Storage::fake('race-results');

        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $filePath = $race->uuid.'/test-results.xml';
        Storage::disk('race-results')->put($filePath, '<table></table>');

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
            'file_name' => $filePath,
        ]);

        ParticipantResult::factory()->count(3)->create([
            'run_result_id' => $runResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->delete(route('results.destroy', $runResult));

        $response->assertRedirect(route('races.results.index', $race));
        $response->assertSessionHas('flash.banner');

        $this->assertDatabaseCount('run_results', 0);
        $this->assertDatabaseCount('participant_results', 0);

        Storage::disk('race-results')->assertMissing($filePath);
    }

    public function test_tireagent_cannot_upload_results(): void
    {
        $user = User::factory()->tireagent()->create();
        $race = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.store', $race), [
                'files' => [],
            ]);

        $response->assertForbidden();
    }

    public function test_tireagent_cannot_delete_results(): void
    {
        $user = User::factory()->tireagent()->create();

        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('results.destroy', $runResult));

        $response->assertForbidden();
    }

    public function test_toggle_publish_publishes_result(): void
    {
        $user = User::factory()->admin()->create();

        $runResult = RunResult::factory()->create([
            'published_at' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('results.toggle-publish', $runResult));

        $response->assertRedirect();
        $response->assertSessionHas('flash.banner');

        $runResult->refresh();
        $this->assertNotNull($runResult->published_at);
        $this->assertTrue($runResult->isPublished());
    }

    public function test_toggle_publish_unpublishes_result(): void
    {
        $user = User::factory()->admin()->create();

        $runResult = RunResult::factory()->published()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('results.toggle-publish', $runResult));

        $response->assertRedirect();
        $response->assertSessionHas('flash.banner');

        $runResult->refresh();
        $this->assertNull($runResult->published_at);
        $this->assertFalse($runResult->isPublished());
    }

    public function test_toggle_publish_requires_authorization(): void
    {
        $user = User::factory()->tireagent()->create();

        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('results.toggle-publish', $runResult));

        $response->assertForbidden();
    }

    public function test_link_participants_dispatches_job(): void
    {
        Queue::fake();

        $user = User::factory()->admin()->create();
        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('results.link-participants', $runResult));

        $response->assertRedirect();
        Queue::assertPushed(LinkParticipantResults::class, function ($job) use ($runResult) {
            return $job->runResult->is($runResult);
        });
    }

    public function test_publish_all_publishes_unpublished_results(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();
        $unpublished1 = RunResult::factory()->create(['race_id' => $race->getKey(), 'published_at' => null]);
        $unpublished2 = RunResult::factory()->create(['race_id' => $race->getKey(), 'published_at' => null]);
        $alreadyPublished = RunResult::factory()->published()->create(['race_id' => $race->getKey()]);

        $this->actingAs($user)->post(route('races.results.publish-all', $race))->assertRedirect();

        $this->assertNotNull($unpublished1->fresh()->published_at);
        $this->assertNotNull($unpublished2->fresh()->published_at);
        $this->assertEquals($alreadyPublished->published_at, $alreadyPublished->fresh()->published_at);
    }

    public function test_publish_all_requires_authorization(): void
    {
        $user = User::factory()->tireagent()->create();
        $race = Race::factory()->create();

        $this->actingAs($user)->post(route('races.results.publish-all', $race))->assertForbidden();
    }

    public function test_link_all_participants_dispatches_job_for_each_result(): void
    {
        Queue::fake();

        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();
        $results = RunResult::factory()->count(3)->create(['race_id' => $race->getKey()]);

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.link-participants', $race));

        $response->assertRedirect();
        Queue::assertPushed(LinkParticipantResults::class, 3);
        $results->each(fn ($result) => Queue::assertPushed(
            LinkParticipantResults::class,
            fn ($job) => $job->runResult->is($result)
        ));
    }

    public function test_link_all_participants_requires_authorization(): void
    {
        Queue::fake();

        $user = User::factory()->tireagent()->create();
        $race = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('races.results.link-participants', $race));

        $response->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_link_participants_requires_authorization(): void
    {
        Queue::fake();

        $user = User::factory()->tireagent()->create();
        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post(route('results.link-participants', $runResult));

        $response->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_edit_form_shows_run_result(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        ParticipantResult::factory()->count(3)->create([
            'run_result_id' => $runResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('results.edit', $runResult));

        $response->assertSuccessful();
        $response->assertViewHas('runResult');
        $response->assertViewHas('participantResults');
        $response->assertSee($runResult->title);
    }

    public function test_edit_requires_authorization(): void
    {
        $user = User::factory()->tireagent()->create();

        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('results.edit', $runResult));

        $response->assertForbidden();
    }

    public function test_run_result_title_and_session_updated(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
            'title' => 'Old Title',
            'run_type' => RunType::RACE_1,
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => 'New Title',
                'run_type' => RunType::QUALIFY->value,
                'participant_results' => [],
            ]);

        $response->assertRedirect(route('results.show', $runResult));
        $response->assertSessionHas('flash.banner');

        $runResult->refresh();
        $this->assertEquals('New Title', $runResult->title);
        $this->assertEquals(RunType::QUALIFY, $runResult->run_type);
    }

    public function test_run_result_red_flag_can_be_set_and_unset(): void
    {
        $user = User::factory()->admin()->create();

        $runResult = RunResult::factory()->create([
            'run_type' => RunType::RACE_1,
        ]);

        $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => RunType::RACE_1->value,
                'red_flag' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($runResult->fresh()->red_flag);

        $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => RunType::RACE_1->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($runResult->fresh()->red_flag);
    }

    public function test_participant_result_fields_updated(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $participantResult = ParticipantResult::factory()->create([
            'run_result_id' => $runResult->getKey(),
            'bib' => 10,
            'name' => 'Old Name',
            'category' => 'Old Category',
            'best_lap_time' => '00:01:00.000',
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $participantResult->getKey(),
                        'bib' => 99,
                        'name' => 'New Name',
                        'category' => 'New Category',
                        'participant_id' => null,
                    ],
                ],
            ]);

        $response->assertRedirect(route('results.show', $runResult));

        $participantResult->refresh();
        $this->assertEquals(99, $participantResult->bib);
        $this->assertEquals('New Name', $participantResult->name);
        $this->assertEquals('New Category', $participantResult->category);
        $this->assertEquals('00:01:00.000', $participantResult->best_lap_time);
    }

    public function test_participant_result_linked_to_participant(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $participant = Participant::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $participantResult = ParticipantResult::factory()->create([
            'run_result_id' => $runResult->getKey(),
            'participant_id' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $participantResult->getKey(),
                        'bib' => $participantResult->bib,
                        'name' => $participantResult->name,
                        'category' => $participantResult->category,
                        'participant_id' => $participant->getKey(),
                    ],
                ],
            ]);

        $response->assertRedirect(route('results.show', $runResult));

        $participantResult->refresh();
        $this->assertEquals($participant->getKey(), $participantResult->participant_id);
    }

    public function test_participant_result_unlinked(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $participant = Participant::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $participantResult = ParticipantResult::factory()->create([
            'run_result_id' => $runResult->getKey(),
            'participant_id' => $participant->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $participantResult->getKey(),
                        'bib' => $participantResult->bib,
                        'name' => $participantResult->name,
                        'category' => $participantResult->category,
                        'participant_id' => null,
                    ],
                ],
            ]);

        $response->assertRedirect(route('results.show', $runResult));

        $participantResult->refresh();
        $this->assertNull($participantResult->participant_id);
    }

    public function test_update_rejects_participant_result_id_from_different_run_result(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $otherRunResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $otherParticipantResult = ParticipantResult::factory()->create([
            'run_result_id' => $otherRunResult->getKey(),
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $otherParticipantResult->getKey(),
                        'bib' => 1,
                        'name' => 'Test',
                        'category' => 'Cat',
                        'participant_id' => null,
                    ],
                ],
            ]);

        $response->assertSessionHasErrors('participant_results.0.id');
    }

    public function test_linking_participant_syncs_category_id(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $participant = Participant::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $participantResult = ParticipantResult::factory()->create([
            'run_result_id' => $runResult->getKey(),
            'participant_id' => null,
            'category_id' => null,
        ]);

        $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $participantResult->getKey(),
                        'bib' => $participantResult->bib,
                        'name' => $participantResult->name,
                        'category' => $participantResult->category,
                        'participant_id' => $participant->getKey(),
                    ],
                ],
            ]);

        $participantResult->refresh();
        $this->assertEquals($participant->category_id, $participantResult->category_id);
    }

    public function test_unlinking_participant_clears_category_id(): void
    {
        $user = User::factory()->admin()->create();
        $race = Race::factory()->create();

        $participant = Participant::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $runResult = RunResult::factory()->create([
            'race_id' => $race->getKey(),
        ]);

        $participantResult = ParticipantResult::factory()->create([
            'run_result_id' => $runResult->getKey(),
            'participant_id' => $participant->getKey(),
            'category_id' => $participant->category_id,
        ]);

        $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => $runResult->title,
                'run_type' => $runResult->run_type->value,
                'participant_results' => [
                    [
                        'id' => $participantResult->getKey(),
                        'bib' => $participantResult->bib,
                        'name' => $participantResult->name,
                        'category' => $participantResult->category,
                        'participant_id' => null,
                    ],
                ],
            ]);

        $participantResult->refresh();
        $this->assertNull($participantResult->category_id);
    }

    public function test_update_requires_authorization(): void
    {
        $user = User::factory()->tireagent()->create();

        $runResult = RunResult::factory()->create();

        $response = $this
            ->actingAs($user)
            ->put(route('results.update', $runResult), [
                'title' => 'Test',
                'run_type' => RunType::RACE_1->value,
                'participant_results' => [],
            ]);

        $response->assertForbidden();
    }
}
