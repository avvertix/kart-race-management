<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;
use Spatie\OneTimePasswords\Models\OneTimePassword;

Schedule::command('licence-requests:prune-documents')->daily()->withoutOverlapping();
Schedule::command('notifications:prune-read')->daily()->withoutOverlapping();
Schedule::command('users:prune-unconfirmed')->daily()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [OneTimePassword::class]])->daily()->withoutOverlapping();
Schedule::command('licence-requests:remind-unfinished')->dailyAt('09:00')->timezone(config('races.timezone'))->withoutOverlapping();
Schedule::command('licence-requests:notify-organizers')->dailyAt('08:00')->timezone(config('races.timezone'))->withoutOverlapping();
Schedule::command('licence-requests:send-comments')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('enrollments:remind-balance')->dailyAt('09:00')->timezone(config('races.timezone'))->withoutOverlapping();
