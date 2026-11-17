<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('buyers see the buyer dashboard', function () {
    $this->actingAs(User::factory()->buyer()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard/buyer'));
});

test('sellers in seller mode see the seller dashboard', function () {
    $this->actingAs(User::factory()->seller()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard/seller'));
});

test('unverified users must verify their email first', function () {
    $this->actingAs(User::factory()->buyer()->unverified()->create())
        ->get('/dashboard')
        ->assertRedirect(route('verification.notice'));
});
