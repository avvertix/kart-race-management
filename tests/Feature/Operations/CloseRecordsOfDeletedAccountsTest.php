<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use Illuminate\Support\Facades\DB;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class CloseRecordsOfDeletedAccountsTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_the_records_of_accounts_deleted_before_are_closed_or_left_without_an_owner(): void
    {
        $open = Enrollment::factory()->create();
        $confirmed = Enrollment::factory()->confirmed()->create();
        $draft = LicenceRequest::factory()->create();
        DB::table('users')->whereIn('id', [$open->user_id, $confirmed->user_id, $draft->user_id])->delete();

        $this->process();

        $this->assertSame(EnrollmentStatus::Withdrawn, $open->refresh()->status);
        $this->assertNull($open->user_id);
        $this->assertSame(EnrollmentStatus::Confirmed, $confirmed->refresh()->status);
        $this->assertNull($confirmed->user_id);
        $this->assertModelMissing($draft);
    }

    public function test_records_with_an_account_or_already_without_an_owner_do_not_change(): void
    {
        Enrollment::factory()->create();
        Enrollment::factory()->create(['user_id' => null]);
        $rows = DB::table('enrollments')->orderBy('id')->get()->all();

        $this->travel(1)->day();
        $this->process();

        $this->assertEquals($rows, DB::table('enrollments')->orderBy('id')->get()->all());
    }

    private function process(): void
    {
        $this->artisan('operations:process 2026_12_30_100500_close_records_of_deleted_accounts --test')->assertSuccessful();
    }
}
