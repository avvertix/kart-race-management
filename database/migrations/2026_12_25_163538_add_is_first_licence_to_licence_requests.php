<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('licence_requests', function (Blueprint $table) {
            // Whether the holder had no licence last year, null until the requester answers
            $table->boolean('is_first_licence')->nullable()->after('includes_competitor');
        });

        // Until now a request with last year's number was always a renewal
        DB::table('licence_requests')->whereNotNull('previous_licence_number_hash')->update(['is_first_licence' => false]);
    }
};
