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
        Schema::table('promo_codes', function (Blueprint $table) {
            // The award, usually of a past championship, the code is a prize of, and the position in its ranking it rewards.
            // At most one code per position, so prizes are not issued twice
            $table->foreignId('championship_award_id')->nullable()->after('notes');

            $table->unsignedSmallInteger('award_position')->nullable()->after('championship_award_id');

            $table->unique(['championship_award_id', 'award_position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropUnique(['championship_award_id', 'award_position']);
            $table->dropColumn(['championship_award_id', 'award_position']);
        });
    }
};
