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
        Schema::table('run_results', function (Blueprint $table) {
            $table->boolean('red_flag')->default(false)->after('promoted_to');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('run_results', function (Blueprint $table) {
            $table->dropColumn('red_flag');
        });
    }
};
