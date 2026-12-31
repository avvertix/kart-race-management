<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\OneTimeCodes\ConfirmWithCode;
use App\Actions\OneTimeCodes\SendSignInCode;
use App\Actions\OneTimeCodes\SignInWithCode;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\OneTimeCodeLimits;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;
use Laravel\Fortify\Features;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Sign in or create an account without leaving the page. Guests say whether they have an account, then use their
 * password, a passkey or a one-time code sent by email. A signed-in User confirms with a code that the address is
 * theirs, when never confirmed or in place of the password they don't have.
 */
class AccountStep extends Component
{
    use ProfileValidationRules;

    private const CHOOSE = 'choose';

    private const EXISTING = 'existing';

    private const NEW = 'new';

    private const CONFIRM = 'confirm';

    private const CODE = 'code';

    #[Locked]
    public string $step = self::CHOOSE;

    /**
     * The step the code was asked from, where "Change email" goes back to.
     */
    #[Locked]
    public string $askedFrom = self::EXISTING;

    /**
     * The page to come back to. Without one, the page the User was going to, or the dashboard.
     */
    #[Locked]
    public ?string $returnTo = null;

    /**
     * Offer only the code, on the page reached from the sign-in form.
     */
    #[Locked]
    public bool $codeOnly = false;

    public string $email = '';

    public string $name = '';

    public bool $privacy = false;

    public bool $remember = false;

    public string $code = '';

    /**
     * Honeypot field, filled in only by bots.
     */
    public string $website = '';

    public function mount(?string $returnTo = null, bool $codeOnly = false): void
    {
        $this->returnTo = $returnTo;
        $this->codeOnly = $codeOnly;

        $user = Auth::user();

        if ($user instanceof User) {
            $this->step = self::CONFIRM;
            $this->email = $user->email;

            return;
        }

        $this->rememberPage();

        $typedEmail = old('email');
        $this->email = is_string($typedEmail) ? $typedEmail : '';

        $signInErrors = $this->passwordSignInErrors();

        foreach ($signInErrors as $field => $message) {
            $this->addError($field, $message);
        }

        if ($codeOnly || $signInErrors !== [] || ! $this->canRegister()) {
            $this->step = self::EXISTING;
        }
    }

    public function haveAccount(): void
    {
        $this->goTo(self::EXISTING);
    }

    public function newAccount(): void
    {
        abort_unless($this->canRegister(), 404);

        $this->goTo(self::NEW);
    }

    public function back(): void
    {
        $this->goTo($this->step === self::CODE ? $this->askedFrom : self::CHOOSE);
    }

    /**
     * Send a code, or a new one. The page says the same whether or not the address has an account.
     */
    public function sendCode(SendSignInCode $sendSignInCode): void
    {
        $from = $this->step === self::CODE ? $this->askedFrom : $this->step;

        $user = Auth::user();

        if ($user instanceof User) {
            OneTimeCodeLimits::countSending($user->email);

            $user->sendOneTimePassword();
        } else {
            $this->email = mb_strtolower(mb_trim($this->email));

            $isNew = $from === self::NEW;

            $this->validate([
                'email' => ['required', 'string', 'email', 'max:255'],
                'website' => ['prohibited'],
                ...($isNew ? ['name' => $this->nameRules(), 'privacy' => ['accepted']] : []),
            ], attributes: $this->fieldNames());

            $sendSignInCode($this->email, $isNew ? $this->name : null);
        }

        $this->askedFrom = $from;
        $this->goTo(self::CODE);
        $this->dispatch('one-time-code-sent');
    }

    public function verifyCode(SignInWithCode $signInWithCode, ConfirmWithCode $confirmWithCode): void
    {
        $this->code = (string) preg_replace('/\D/', '', $this->code);

        $this->validate(['code' => ['required', 'digits:'.config('one-time-passwords.password_length')]], attributes: $this->fieldNames());

        $user = Auth::user();

        if ($user instanceof User) {
            $confirmWithCode($user, $this->code);

            $this->leave();

            return;
        }

        $this->rememberPage();

        if (! $signInWithCode($this->email, $this->code, $this->askedFrom === self::NEW ? $this->name : null, $this->remember)) {
            $this->redirectRoute('two-factor.login');

            return;
        }

        session()->flash('signed-in-with-code', true);

        $this->leave();
    }

    public function canRegister(): bool
    {
        return Features::enabled(Features::registration());
    }

    public function render(): View
    {
        return view('livewire.account-step');
    }

    /**
     * What was wrong with the password form, which is posted to the normal sign-in and comes back here.
     *
     * @return array<string, string>
     */
    private function passwordSignInErrors(): array
    {
        $errors = session('errors');

        return $errors instanceof ViewErrorBag
            ? array_filter(['email' => $errors->first('email'), 'password' => $errors->first('password')])
            : [];
    }

    /**
     * Come back here also after signing in with the password, a passkey or the two-factor challenge, which redirect
     * to the page the User was going to.
     */
    private function rememberPage(): void
    {
        if ($this->returnTo !== null) {
            session()->put('url.intended', $this->returnTo);
        }
    }

    private function leave(): void
    {
        if ($this->returnTo !== null) {
            session()->forget('url.intended');

            $this->redirect($this->returnTo);

            return;
        }

        $this->redirectIntended(route('dashboard', absolute: false));
    }

    private function goTo(string $step): void
    {
        $this->step = $step;
        $this->code = '';
        $this->resetErrorBag();
    }

    /**
     * @return array<string, string>
     */
    private function fieldNames(): array
    {
        return [
            'email' => __('Email address'),
            'name' => __('Name'),
            'privacy' => __('Privacy Policy'),
            'code' => __('Code'),
        ];
    }
}
