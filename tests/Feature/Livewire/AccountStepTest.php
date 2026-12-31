<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\AccountStep;
use App\Models\User;
use App\Notifications\OneTimeCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class AccountStepTest extends TestCase
{
    use FastRefreshDatabase;

    private const PAGE = 'http://localhost/licence-renewal';

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.timebox_duration' => 0]);

        Notification::fake();
    }

    public function test_a_new_address_gets_a_confirmed_driver_account_with_the_code(): void
    {
        $step = $this->askAsNew('New.Driver@example.com')->assertSet('step', 'code');

        $user = User::query()->where('email', 'new.driver@example.com')->firstOrFail();

        $this->assertSame('driver', $user->role);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertGuest();

        $step->set('code', $this->codeSentTo($user))->call('verifyCode')->assertRedirect(self::PAGE);

        $user->refresh();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->hasPassword());
        $this->assertNull($user->awaiting_code_since);
    }

    public function test_a_new_account_needs_the_name_and_the_privacy_consent(): void
    {
        Livewire::test(AccountStep::class, ['returnTo' => self::PAGE])
            ->call('newAccount')
            ->set('email', 'new@example.com')
            ->call('sendCode')
            ->assertHasErrors(['name' => 'required', 'privacy' => 'accepted']);

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_the_honeypot_blocks_bots(): void
    {
        $this->askAsNew('bot@example.com', ['website' => 'https://spam.example'])->assertHasErrors('website');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
    }

    public function test_the_code_signs_in_an_existing_driver_who_says_to_be_new(): void
    {
        $user = User::factory()->create(['name' => 'Known Driver']);

        $this->askAsNew($user->email)->set('code', $this->codeSentTo($user))->call('verifyCode')->assertRedirect(self::PAGE);

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Known Driver', $user->fresh()->name);
        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_an_unknown_address_gets_the_same_reply_as_a_registered_one(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'nobody@example.com'] as $email) {
            $this->askAsExisting($email)
                ->assertHasNoErrors()
                ->assertSet('step', 'code')
                ->set('code', '000')
                ->call('verifyCode')
                ->assertHasErrors('code')
                ->set('code', $this->wrongCodeFor($user))
                ->call('verifyCode')
                ->assertSee('The code is not correct');
        }

        Notification::assertSentTimes(OneTimeCode::class, 1);
        $this->assertDatabaseMissing('users', ['email' => 'nobody@example.com']);
        $this->assertGuest();
    }

    public function test_other_roles_get_no_code(): void
    {
        $organizer = User::factory()->organizer()->create();

        $this->askAsExisting($organizer->email)->assertHasNoErrors()->assertSet('step', 'code');
        $this->askAsNew($organizer->email)->assertHasNoErrors()->assertSet('step', 'code');

        Notification::assertNothingSent();
    }

    public function test_an_expired_code_is_refused(): void
    {
        $user = User::factory()->create();
        $step = $this->askAsExisting($user->email);
        $code = $this->codeSentTo($user);

        $this->travel(11)->minutes();

        $step->set('code', $code)->call('verifyCode')->assertHasErrors('code')->assertSee('This code has expired');

        $this->assertGuest();
    }

    public function test_a_code_works_from_another_network(): void
    {
        $user = User::factory()->create();
        $step = $this->askAsExisting($user->email);

        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.9');

        $step->set('code', $this->codeSentTo($user))->call('verifyCode')->assertRedirect(self::PAGE);
    }

    public function test_attempts_are_limited_for_registered_and_unknown_addresses(): void
    {
        $user = User::factory()->create();

        foreach ([$user, null] as $account) {
            $step = $this->askAsExisting($account->email ?? 'nobody@example.com');

            foreach (range(1, 5) as $ignored) {
                $step->set('code', $this->wrongCodeFor($user))->call('verifyCode')->assertSee('The code is not correct');
            }

            $step->set('code', $this->codeSentTo($user))->call('verifyCode')->assertSee('Too many attempts');
        }

        $this->assertGuest();
    }

    public function test_sending_is_limited_by_address(): void
    {
        $step = $this->askAsExisting('driver@example.com');

        foreach (range(1, 4) as $ignored) {
            $step->call('sendCode')->assertHasNoErrors();
        }

        $step->call('sendCode')->assertHasErrors('email');
    }

    public function test_sending_is_limited_by_ip_address(): void
    {
        foreach (range(1, 30) as $number) {
            $this->askAsExisting("driver{$number}@example.com")->assertHasNoErrors();
        }

        $this->askAsExisting('another@example.com')->assertHasErrors('email');
    }

    public function test_two_factor_authentication_is_still_asked_and_leads_back_to_the_page(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->askAsExisting($user->email)
            ->set('remember', true)
            ->set('code', $this->codeSentTo($user))
            ->call('verifyCode')
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code'])
            ->assertRedirect(self::PAGE)
            ->assertCookie(Auth::guard()->getRecallerName());

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_code_confirms_the_address_and_keeps_the_password_and_the_name(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Known Driver']);

        $this->askAsNew($user->email, ['name' => 'Another Name'])
            ->set('code', $this->codeSentTo($user))
            ->call('verifyCode')
            ->assertRedirect(self::PAGE);

        $this->assertAuthenticatedAs($user);

        $user->refresh();

        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('Known Driver', $user->name);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_an_account_created_by_a_code_takes_the_name_of_who_confirms_it(): void
    {
        $this->askAsNew('new@example.com', ['name' => 'Someone Else']);

        $user = User::query()->where('email', 'new@example.com')->firstOrFail();
        $user->oneTimePasswords()->delete();

        $this->askAsNew('new@example.com', ['name' => 'Real Owner'])
            ->set('code', $this->codeSentTo($user))
            ->call('verifyCode')
            ->assertRedirect(self::PAGE);

        $this->assertSame('Real Owner', $user->fresh()->name);
    }

    public function test_codes_only_sign_in_when_registration_is_off(): void
    {
        config(['fortify.features' => []]);

        Livewire::test(AccountStep::class, ['returnTo' => self::PAGE])
            ->assertSet('step', 'existing')
            ->assertDontSee('Create one')
            ->call('newAccount')
            ->assertNotFound();
    }

    public function test_the_password_sign_in_leads_back_to_the_page(): void
    {
        $user = User::factory()->create();

        Livewire::test(AccountStep::class, ['returnTo' => self::PAGE])->call('haveAccount');

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(self::PAGE);
    }

    public function test_remember_me_signs_in_again_a_user_without_password_once_the_session_ends(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->askAsExisting($user->email)
            ->set('remember', true)
            ->set('code', $this->codeSentTo($user))
            ->call('verifyCode');

        $cookie = Cookie::queued(Auth::guard()->getRecallerName());
        $this->assertNotNull($cookie);

        $this->endSession();
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->withCookie($cookie->getName(), $cookie->getValue())->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);

        $user->update(['password' => '!password1']);

        $this->endSession();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_device_is_not_remembered_unless_asked(): void
    {
        $user = User::factory()->create();

        $this->askAsExisting($user->email)->set('code', $this->codeSentTo($user))->call('verifyCode');

        $this->assertAuthenticatedAs($user);
        $this->assertNull(Cookie::queued(Auth::guard()->getRecallerName()));
    }

    public function test_a_signed_in_user_confirms_the_address_and_keeps_the_password(): void
    {
        $user = User::factory()->unverified()->create();

        Livewire::actingAs($user)
            ->test(AccountStep::class, ['returnTo' => self::PAGE])
            ->assertSet('step', 'confirm')
            ->call('sendCode')
            ->set('code', $this->codeSentTo($user))
            ->call('verifyCode')
            ->assertRedirect(self::PAGE);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertTrue($user->fresh()->hasPassword());
        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_the_email_is_in_the_language_of_the_page(): void
    {
        app()->setLocale('it');

        $this->askAsNew('pilota@example.com');

        $user = User::query()->where('email', 'pilota@example.com')->firstOrFail();

        $this->assertSame('it', $user->preferredLocale());

        Notification::assertSentTo($user, function (OneTimeCode $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return str_contains($mail->subject, 'è il tuo codice')
                && str_contains((string) $mail->render(), $notification->oneTimePassword->password);
        });
    }

    private function endSession(): void
    {
        Auth::forgetGuards();
        session()->flush();
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function askAsNew(string $email, array $fields = []): Testable
    {
        return Livewire::test(AccountStep::class, ['returnTo' => self::PAGE])
            ->call('newAccount')
            ->set(['email' => $email, 'name' => 'New Driver', 'privacy' => true, ...$fields])
            ->call('sendCode');
    }

    private function askAsExisting(string $email): Testable
    {
        return Livewire::test(AccountStep::class, ['returnTo' => self::PAGE])
            ->call('haveAccount')
            ->set('email', $email)
            ->call('sendCode');
    }

    private function codeSentTo(User $user): string
    {
        return $user->oneTimePasswords()->firstOrFail()->password;
    }

    private function wrongCodeFor(User $user): string
    {
        return $this->codeSentTo($user) === '111111' ? '222222' : '111111';
    }
}
