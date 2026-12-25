<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accounts created with a one-time code have no password until their User sets one. While the first code has not
     * been entered they are only a placeholder for the email address, deleted when never used.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->timestamp('awaiting_code_since')->nullable()->index();
        });
    }
};
