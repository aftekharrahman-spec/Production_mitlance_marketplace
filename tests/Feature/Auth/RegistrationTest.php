<?php

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\User;

$validPayload = fn (array $overrides = []) => array_merge([
    'name' => 'Test User',
    'username' => 'testuser',
    'email' => 'test@example.com',
    'password' => 'password',
    'password_confirmation' => 'password',
], $overrides);

test('registration screen can be rendered', function () {
    $this->get('/register')->assertOk();
});

test('new users can register as buyers by default', function () use ($validPayload) {
    $this->post('/register', $validPayload())
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::firstWhere('email', 'test@example.com');
    expect($user->hasRole(Role::Buyer->value))->toBeTrue()
        ->and($user->isSeller())->toBeFalse()
        ->and($user->active_mode)->toBe(AccountMode::Buyer)
        ->and($user->is_staff)->toBeFalse();
});

test('users registering to sell get the seller role and seller mode', function () use ($validPayload) {
    $this->post('/register', $validPayload(['intent' => 'seller']));

    $user = User::firstWhere('email', 'test@example.com');
    expect($user->hasAllRoles([Role::Buyer->value, Role::Seller->value]))->toBeTrue()
        ->and($user->active_mode)->toBe(AccountMode::Seller);
});

test('username and email are normalised to lowercase', function () use ($validPayload) {
    $this->post('/register', $validPayload(['username' => '  TestUser ', 'email' => 'Test@Example.com']));

    expect(User::firstWhere('username', 'testuser'))->not->toBeNull();
});

test('registration rejects invalid or reserved usernames', function (string $username) use ($validPayload) {
    $this->post('/register', $validPayload(['username' => $username]))
        ->assertSessionHasErrors('username');

    $this->assertGuest();
})->with(['admin', 'ab', '1startsdigit', 'has space', 'bad-char!']);

test('registration rejects a duplicate username', function () use ($validPayload) {
    User::factory()->create(['username' => 'testuser']);

    $this->post('/register', $validPayload())->assertSessionHasErrors('username');
});

test('registration cannot escalate privileges via mass assignment', function () use ($validPayload) {
    $this->post('/register', $validPayload(['is_staff' => true, 'status' => 'active', 'intent' => 'buyer']));

    expect(User::firstWhere('email', 'test@example.com')->is_staff)->toBeFalse();
});
