<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register()
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => '!password1',
            'password_confirmation' => '!password1',
            'privacy' => 'on',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        $this->assertEquals('driver', $user->role);
    }

    public function test_registration_refused_without_accepting_the_privacy_policy(): void
    {
        $this
            ->from('/register')
            ->followingRedirects()
            ->post('/register', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'password' => '!password1',
                'password_confirmation' => '!password1',
            ])
            ->assertOk()
            ->assertSee('The Privacy Policy must be accepted.');

        $this->assertGuest();

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_honeypot_blocks_bot_registration()
    {
        $response = $this
            ->from('/register')
            ->post('/register', [
                'name' => 'Bot User',
                'email' => 'bot@example.com',
                'password' => '!password1',
                'password_confirmation' => '!password1',
                'privacy' => 'on',
                'website' => 'https://spam-site.com',
            ]);

        $this->assertGuest();
        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('website');

        $this->assertDatabaseMissing('users', [
            'email' => 'bot@example.com',
        ]);
    }
}
