<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Livewire\AccountStep;
use App\Livewire\Settings\DeleteUserForm;
use App\Livewire\Settings\Security;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

/**
 * Accounts created with a one-time code have no password until their User sets one.
 */
class PasswordlessUserTest extends TestCase
{
    use FastRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.timebox_duration' => 0]);

        Notification::fake();
    }

    public function test_the_password_sign_in_refuses_a_user_without_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_the_sign_in_page_offers_the_code_and_leads_to_the_dashboard(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->get(route('login'))->assertSee(route('login.code'));
        $this->get(route('login.code'))->assertOk()->assertSeeLivewire(AccountStep::class);

        Livewire::test(AccountStep::class, ['codeOnly' => true])
            ->set('email', $user->email)
            ->call('sendCode')
            ->set('code', $user->oneTimePasswords()->firstOrFail()->password)
            ->call('verifyCode')
            ->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('security.edit'))->assertOk()->assertDontSee('Current password');
    }

    public function test_secure_pages_ask_for_a_code_in_place_of_the_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->get(route('password.confirm'))->assertOk()->assertSeeLivewire(AccountStep::class);

        Livewire::test(AccountStep::class)
            ->call('sendCode')
            ->set('code', $user->oneTimePasswords()->firstOrFail()->password)
            ->call('verifyCode')
            ->assertRedirect(route('security.edit'));

        $this->get(route('security.edit'))->assertOk();
    }

    public function test_the_code_is_asked_again_once_the_confirmation_expires(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->signInWithCode($user)->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('security.edit'))->assertOk();

        $this->travel(config('auth.password_timeout') + 1)->seconds();

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->confirmWithCode($user)->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
    }

    public function test_a_remembered_device_confirms_with_a_code(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->signInWithCode($user, remember: true);
        $cookie = Cookie::queued(Auth::guard()->getRecallerName());

        Auth::forgetGuards();
        session()->flush();

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get(route('security.edit'))
            ->assertRedirect(route('password.confirm'));

        $this->assertAuthenticatedAs($user);
        $this->confirmWithCode($user)->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
    }

    public function test_secure_pages_open_with_a_code_after_the_two_factor_challenge(): void
    {
        $user = User::factory()->create(['password' => null]);
        $user->forceFill([
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->signInWithCode($user)->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code']);

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->confirmWithCode($user)->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
    }

    public function test_no_typed_password_opens_secure_pages(): void
    {
        $user = User::factory()->create(['password' => null]);

        foreach (['', $user->name, 'password'] as $password) {
            $this->actingAs($user)
                ->post(route('password.confirm.store'), ['password' => $password])
                ->assertSessionHasErrors('password');
        }

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    }

    public function test_a_driver_without_password_who_becomes_organizer_can_still_set_one(): void
    {
        $user = User::factory()->organizer()->create(['password' => null]);

        $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->confirmWithCode($user)->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
    }

    public function test_the_first_password_needs_no_current_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        Livewire::actingAs($user)
            ->test(Security::class)
            ->set('password', '!password1')
            ->set('password_confirmation', '!password1')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSee('Current password');

        $this->assertTrue(Hash::check('!password1', $user->fresh()->password));
    }

    public function test_the_forgotten_password_link_sets_the_first_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => '!password1',
                'password_confirmation' => '!password1',
            ])->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue(Hash::check('!password1', $user->fresh()->password));
    }

    public function test_deleting_the_account_needs_a_recent_code(): void
    {
        $user = User::factory()->create(['password' => null]);

        Livewire::actingAs($user)->test(DeleteUserForm::class)->call('deleteUser')->assertRedirect(route('password.confirm'));

        $this->assertModelExists($user);

        session()->passwordConfirmed();

        Livewire::actingAs($user)->test(DeleteUserForm::class)->call('deleteUser')->assertRedirect('/');

        $this->assertModelMissing($user);
    }

    public function test_only_accounts_whose_code_was_never_entered_are_deleted_after_a_week(): void
    {
        $unused = User::factory()->unverified()->create(['password' => null]);
        $recent = User::factory()->unverified()->create(['password' => null]);
        $withPassword = User::factory()->unverified()->create();
        $changedEmail = User::factory()->unverified()->create(['password' => null, 'created_at' => now()->subYear()]);

        $unused->forceFill(['awaiting_code_since' => now()->subDays(8)])->save();
        $recent->forceFill(['awaiting_code_since' => now()->subDays(6)])->save();
        $withPassword->forceFill(['awaiting_code_since' => now()->subDays(8)])->save();

        $this->artisan('users:prune-unconfirmed')->assertSuccessful();

        $this->assertModelMissing($unused);
        $this->assertModelExists($recent);
        $this->assertModelExists($withPassword);
        $this->assertModelExists($changedEmail);
    }

    public function test_an_old_account_is_kept_while_it_waits_for_a_code_or_owns_something(): void
    {
        $unused = User::factory()->unverified()->create(['password' => null]);
        $askedAgain = User::factory()->unverified()->create(['password' => null]);
        $enrolled = User::factory()->unverified()->create(['password' => null]);
        $withRequest = User::factory()->unverified()->create(['password' => null]);
        $withLicence = User::factory()->unverified()->create(['password' => null]);

        foreach ([$unused, $askedAgain, $enrolled, $withRequest, $withLicence] as $user) {
            $user->forceFill(['awaiting_code_since' => now()->subDays(8)])->save();
        }

        Enrollment::factory()->create(['user_id' => $enrolled->getKey()]);
        LicenceRequest::factory()->create(['user_id' => $withRequest->getKey()]);
        Licence::factory()->create(['user_id' => $withLicence->getKey()]);
        $askedAgain->sendOneTimePassword();

        $this->artisan('users:prune-unconfirmed')->assertSuccessful();

        $this->assertModelMissing($unused);
        $this->assertModelExists($askedAgain);
        $this->assertModelExists($enrolled);
        $this->assertModelExists($withRequest);
        $this->assertModelExists($withLicence);

        $this->travel(11)->minutes();
        $this->artisan('users:prune-unconfirmed')->assertSuccessful();

        $this->assertModelMissing($askedAgain);
    }

    private function signInWithCode(User $user, bool $remember = false): Testable
    {
        return Livewire::test(AccountStep::class, ['codeOnly' => true])
            ->set(['email' => $user->email, 'remember' => $remember])
            ->call('sendCode')
            ->set('code', $user->oneTimePasswords()->firstOrFail()->password)
            ->call('verifyCode');
    }

    private function confirmWithCode(User $user): Testable
    {
        return Livewire::test(AccountStep::class)
            ->assertSet('step', 'confirm')
            ->call('sendCode')
            ->set('code', $user->oneTimePasswords()->latest('id')->firstOrFail()->password)
            ->call('verifyCode');
    }
}
