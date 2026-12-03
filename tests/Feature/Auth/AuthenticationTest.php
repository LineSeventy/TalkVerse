<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('root redirects guests to login and authenticated users to chat', function () {
    $this->get('/')->assertRedirect('/login');

    $user = User::factory()->create();

    $this->actingAs($user)->get('/')->assertRedirect('/chat');
});

test('guests cannot access chat', function () {
    $this->get('/chat')->assertRedirect('/login');
});

test('users can register with a valid username', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'username' => 'test_user_1',
        'email' => 'test@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect('/chat');
    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'username' => 'test_user_1',
    ]);
});

test('registration normalizes uppercase username to lowercase', function () {
    $response = $this->post('/register', [
        'name' => 'Upper User',
        'username' => 'Upper_User_99',
        'email' => 'upper@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect('/chat');
    $this->assertDatabaseHas('users', [
        'email' => 'upper@example.com',
        'username' => 'upper_user_99',
    ]);
});

test('registration rejects duplicate username', function () {
    User::factory()->create(['username' => 'taken_name']);

    $response = $this->from('/register')->post('/register', [
        'name' => 'Another User',
        'username' => 'TAKEN_NAME',
        'email' => 'another@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect('/register');
    $response->assertSessionHasErrors('username');
    $this->assertGuest();
});

test('users can login and logout', function () {
    $user = User::factory()->create([
        'username' => 'login_user',
        'password' => Hash::make('password123'),
    ]);

    $loginResponse = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password123',
    ]);

    $loginResponse->assertRedirect('/chat');
    $this->assertAuthenticatedAs($user);

    $this->get('/chat')->assertOk()->assertSee('@login_user');

    $logoutResponse = $this->post('/logout');

    $logoutResponse->assertRedirect('/');
    $this->assertGuest();
});

test('users can request a password reset link and reset their password', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', [
        'email' => $user->email,
    ])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->get('/reset-password/'.$notification->token.'?email='.urlencode($user->email))
            ->assertOk();

        $resetResponse = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $resetResponse->assertRedirect('/login');

        return Hash::check('new-password-123', $user->fresh()->password);
    });
});
