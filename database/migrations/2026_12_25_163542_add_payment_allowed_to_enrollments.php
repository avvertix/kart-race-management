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
        Schema::table('enrollments', function (Blueprint $table) {
            // The organizer's go-ahead to pay, asked for some first licences, see Enrollment::waitsForPaymentGoAhead()
            $table->timestamp('payment_allowed_at')->nullable();
            $table->foreignId('payment_allowed_by')->nullable();
        });
    }
};
