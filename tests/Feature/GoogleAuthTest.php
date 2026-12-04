<?php

use App\Livewire\ProfileSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('creates a new user from google callback with a valid unique username', function () {
    User::factory()->create(['username' => 'alice']);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-123');
    $socialiteUser->shouldReceive('getEmail')->andReturn('alice@example.com');
    $socialiteUser->shouldReceive('getName')->andReturn('Alice Example');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

    $provider = Mockery::mock();
    $provider->shouldReceive('user')->andReturn($socialiteUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect('/chat');

    $user = User::query()->where('email', 'alice@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->google_id)->toBe('google-123');
    expect($user->password)->toBeNull();
    expect($user->username)->not->toBe('alice');
    expect($user->username)->toMatch('/^[a-z0-9_]{3,24}$/');
    $this->assertAuthenticatedAs($user);
});

it('links an existing user by email on google callback', function () {
    $existing = User::factory()->create([
        'email' => 'bob@example.com',
        'google_id' => null,
    ]);

    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-456');
    $socialiteUser->shouldReceive('getEmail')->andReturn('bob@example.com');
    $socialiteUser->shouldReceive('getName')->andReturn('Bob');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/bob.png');

    $provider = Mockery::mock();
    $provider->shouldReceive('user')->andReturn($socialiteUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect('/chat');
    $existing->refresh();
    expect($existing->google_id)->toBe('google-456');
    $this->assertAuthenticatedAs($existing);
});

it('allows a google user with null password to set an initial password without current_password', function () {
    $user = User::factory()->create([
        'password' => null,
        'google_id' => 'google-789',
    ]);

    Livewire::actingAs($user)
        ->test(ProfileSettings::class)
        ->assertSet('hasPassword', false)
        ->set('password', 'NewSecret123!')
        ->set('password_confirmation', 'NewSecret123!')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertSet('hasPassword', true);

    expect(Hash::check('NewSecret123!', $user->fresh()->password))->toBeTrue();
});
