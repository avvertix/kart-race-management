<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['enrollments', 'licences', 'licence_requests'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                // Null once the account is deleted: what was paid or issued stays for the organizer
                $table->foreignId('user_id')->nullable()->change();
            });
        }
    }
};
