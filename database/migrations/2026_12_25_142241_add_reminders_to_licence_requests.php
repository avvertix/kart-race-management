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
        Schema::table('licence_requests', function (Blueprint $table) {
            // Reminders sent since the last activity, see LicenceRequest::dueReminder()
            $table->unsignedTinyInteger('reminders_sent')->default(0);

            $table->timestamp('reminded_at')->nullable();
        });
    }
};
