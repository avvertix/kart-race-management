<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Payments confirmed before keep no amount: they are taken as covering the current cost.
     */
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            // What the confirmed payment covered, in cents: the total of the cost when the payment was confirmed
            $table->unsignedInteger('payment_confirmed_amount')->nullable()->after('payment_confirmed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn('payment_confirmed_amount');
        });
    }
};
