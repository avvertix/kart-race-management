<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\DeleteUser;
use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class DeleteUserForm extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user. Without a password, they confirm with a one-time code first.
     */
    public function deleteUser(Logout $logout, DeleteUser $deleteUser): void
    {
        if (Auth::user()->hasPassword()) {
            $this->validate([
                'password' => $this->currentPasswordRules(),
            ]);
        } elseif (! $this->recentlyConfirmed()) {
            session()->put('url.intended', route('profile.edit'));

            $this->redirectRoute('password.confirm');

            return;
        }

        $deleteUser(tap(Auth::user(), $logout(...)));

        $this->redirect('/', navigate: true);
    }

    private function recentlyConfirmed(): bool
    {
        return now()->unix() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }
}
