<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use Illuminate\Support\Facades\DB;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class CheckLicenceRequestsPartByPartTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_requests_sent_before_move_to_the_new_flow(): void
    {
        $this->travelTo('2026-12-20 10:00');
        $draft = LicenceRequest::factory()->create();
        $inReview = $this->sentBefore('in_review');
        $toFix = $this->sentBefore('changes_requested');
        $verified = $this->sentBefore('verified');

        $this->travelTo('2026-12-25 10:00');
        $this->process();

        foreach ([$inReview, $toFix, $verified] as $licenceRequest) {
            $licenceRequest->refresh();

            $this->assertEquals('2026-12-20 10:00', $licenceRequest->details_saved_at->format('Y-m-d H:i'));
            $this->assertEquals('2026-12-20 10:00', $licenceRequest->completed_at->format('Y-m-d H:i'));
            $this->assertEquals('2026-12-20 10:00', $licenceRequest->updated_at->format('Y-m-d H:i'));
        }

        $this->assertSame(LicenceRequestStatus::Submitted, $inReview->status);
        $this->assertSame(LicenceRequestStatus::Submitted, $toFix->status);
        $this->assertSame(LicenceRequestStatus::Verified, $verified->status);
        $this->assertNotNull($inReview->organizers_notified_at);
        $this->assertNull($toFix->organizers_notified_at);
        $this->assertNull($draft->refresh()->details_saved_at);
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->travelTo('2026-12-20 10:00');
        $this->sentBefore('in_review');
        $this->sentBefore('changes_requested');
        $incomplete = LicenceRequest::factory()->submitted()->create();

        $this->process();
        $rows = DB::table('licence_requests')->orderBy('id')->get()->all();

        $this->travelTo('2026-12-25 10:00');
        $this->process();

        $this->assertEquals($rows, DB::table('licence_requests')->orderBy('id')->get()->all());
        $this->assertNull($incomplete->refresh()->completed_at);
    }

    /**
     * A request as it was stored before the migration.
     */
    private function sentBefore(string $status): LicenceRequest
    {
        $licenceRequest = LicenceRequest::factory()->submitted()->create(['details_saved_at' => null]);

        DB::table('licence_requests')->where('id', $licenceRequest->getKey())->update(['status' => $status]);

        return $licenceRequest;
    }

    private function process(): void
    {
        $this->artisan('operations:process 2026_12_25_190500_check_licence_requests_part_by_part --test')->assertSuccessful();
    }
}
