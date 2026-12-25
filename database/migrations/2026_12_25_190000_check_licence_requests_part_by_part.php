<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The existing requests are brought to the new flow by the operation of the same name.
     */
    public function up(): void
    {
        Schema::table('licence_requests', function (Blueprint $table) {
            // When the requester last saved the licence, the holder or the parents
            $table->timestamp('details_saved_at')->nullable();

            // When the organizer viewed those details, null when they changed since
            $table->timestamp('details_viewed_at')->nullable();

            // The sections changed since the organizer viewed them, list of LicenceRequestSection
            $table->json('changed_sections')->nullable();

            // When nothing was missing for the first time
            $table->timestamp('completed_at')->nullable();

            // When the organizers were last told what is new to check
            $table->timestamp('organizers_notified_at')->nullable();
        });
    }
};
