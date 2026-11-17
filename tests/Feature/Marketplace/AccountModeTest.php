<?php

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\User;

test('sellers can switch between buyer and seller mode', function () {
    $user = User::factory()->seller()->create();

    $this->actingAs($user)->put('/account/mode', ['mode' => 'buyer'])
        ->assertRedirect(route('dashboard'));
    expect($user->fresh()->active_mode)->toBe(AccountMode::Buyer);

    $this->actingAs($user)->put('/account/mode', ['mode' => 'seller']);
    expect($user->fresh()->active_mode)->toBe(AccountMode::Seller);
});

test('buyers without the seller role are sent to seller activation', function () {
    $user = User::factory()->buyer()->create();

    $this->actingAs($user)->put('/account/mode', ['mode' => 'seller'])
        ->assertRedirect(route('seller.activate.show'));

    expect($user->fresh()->active_mode)->toBe(AccountMode::Buyer);
});

test('invalid modes are rejected', function () {
    $this->actingAs(User::factory()->buyer()->create())
        ->put('/account/mode', ['mode' => 'admin'])
        ->assertSessionHasErrors('mode');
});

test('buyers can activate selling and are sent to onboarding', function () {
    $user = User::factory()->buyer()->create();

    $this->actingAs($user)->post('/become-a-seller')->assertRedirect(route('seller.onboarding.show'));

    $user->refresh();
    expect($user->hasRole(Role::Seller->value))->toBeTrue()
        ->and($user->active_mode)->toBe(AccountMode::Seller)
        ->and($user->sellerProfile)->not->toBeNull();
});

test('staff cannot use marketplace mode switching', function () {
    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->post('/become-a-seller')
        ->assertRedirect(route('admin.dashboard'));
});
