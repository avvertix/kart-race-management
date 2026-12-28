<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Enums\Role;
use App\Features\LicencesAndEnrollments;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Participant;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Laravel\Pennant\Feature;

/**
 * Invites drivers without linked race participations to link them. While a championship is open for enrollment the
 * invitation is a hint below the enrollment section, so it does not compete with enrolling.
 */
class WelcomeNewUser extends Component
{
    public bool $show;

    public bool $asHint = false;

    public function __construct()
    {
        $user = auth()->user();

        $this->show = $user !== null
            && $user->hasRole(Role::Driver)
            && Participant::where(function ($q) use ($user): void {
                $q->where('claimed_by', $user->id)->orWhere('added_by', $user->id);
            })->doesntExist();

        $this->asHint = $this->show
            && Feature::active(LicencesAndEnrollments::class)
            && $user->can('create', Enrollment::class)
            && Championship::openForEnrollment(1)->isNotEmpty();
    }

    public function shouldRender(): bool
    {
        return $this->show;
    }

    public function render(): View|Closure|string
    {
        return view('components.welcome-new-user');
    }
}
