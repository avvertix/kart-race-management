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
        Schema::table('bib_reservations', function (Blueprint $table) {
            // The Enrollment whose own reservation took the place of this one, which comes back if the Enrollment is withdrawn
            $table->foreignId('replaced_by_enrollment_id')->nullable()->after('enrollment_id')->index();
        });
    }
};
