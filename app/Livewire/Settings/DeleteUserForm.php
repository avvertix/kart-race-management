<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\DeleteUser;
use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\User;
use App\Support\AccountRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class DeleteUserForm extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    public bool $acknowledged = false;

    /**
     * What the person was warned about, see AccountRecords::fingerprint().
     */
    #[Locked]
    public ?string $warnedAbout = null;

    public function mount(): void
    {
        $this->warnedAbout = $this->records()->fingerprint();
    }

    /**
     * Delete the currently authenticated user. Without a password, they confirm with a one-time code first. When what
     * is lost changed since they were warned, they read and accept it again.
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

        try {
            // A fresh copy, as signing out saves the signed-in one
            $deleteUser(User::query()->findOrFail(Auth::id()), $this->acknowledged ? $this->warnedAbout : null);
        } catch (ValidationException $exception) {
            $this->warnedAbout = $this->records()->fingerprint();
            $this->acknowledged = false;

            throw $exception;
        }

        $logout();

        $this->redirect('/', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.settings.delete-user-form', ['records' => $this->records()]);
    }

    private function records(): AccountRecords
    {
        return AccountRecords::of((int) Auth::id());
    }

    private function recentlyConfirmed(): bool
    {
        return now()->unix() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }
}
