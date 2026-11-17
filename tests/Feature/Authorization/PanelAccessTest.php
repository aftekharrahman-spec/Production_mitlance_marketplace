<?php

use App\Enums\Role;
use App\Models\User;

dataset('panel access matrix', [
    // [user factory state, /dashboard expectation, /support, /admin]
    'buyer' => [fn () => User::factory()->buyer()->create(), 200, 403, 403],
    'seller' => [fn () => User::factory()->seller()->create(), 200, 403, 403],
    'support' => [fn () => User::factory()->staff(Role::Support)->create(), 'support.dashboard', 200, 403],
    'admin' => [fn () => User::factory()->staff(Role::Admin)->create(), 'admin.dashboard', 200, 200],
    'super admin' => [fn () => User::factory()->staff(Role::SuperAdmin)->create(), 'admin.dashboard', 200, 200],
]);

test('each role can only reach its permitted panels', function (Closure $makeUser, int|string $dashboard, int $support, int $admin) {
    $user = $makeUser();

    $response = $this->actingAs($user)->get('/dashboard');
    is_int($dashboard)
        ? $response->assertStatus($dashboard)
        : $response->assertRedirect(route($dashboard)); // staff are bounced to their own panel

    $this->actingAs($user)->get('/support')->assertStatus($support);
    $this->actingAs($user)->get('/admin')->assertStatus($admin);
})->with('panel access matrix');

test('guests are redirected to login from staff panels', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/support', '/admin']);

test('login redirects each role to its home panel', function (Role $role, string $route) {
    $user = User::factory()->staff($role)->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route($route, absolute: false));
})->with([
    [Role::SuperAdmin, 'admin.dashboard'],
    [Role::Admin, 'admin.dashboard'],
    [Role::Support, 'support.dashboard'],
]);

test('super admin passes every gate even without an explicit permission', function () {
    $user = User::factory()->staff(Role::SuperAdmin)->create();

    expect($user->can('some.future.ability'))->toBeTrue();
});

test('suspended users cannot log in', function () {
    $user = User::factory()->buyer()->suspended()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('users suspended mid-session are logged out on their next request', function () {
    $user = User::factory()->buyer()->create();
    $this->actingAs($user);

    $user->forceFill(['status' => 'suspended'])->save();

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('authenticated users visiting guest pages go to their home panel', function () {
    $this->actingAs(User::factory()->staff(Role::Support)->create())
        ->get('/login')
        ->assertRedirect(route('support.dashboard'));
});

test('shared inertia props expose roles and permissions', function () {
    $this->actingAs(User::factory()->staff(Role::Support)->create())
        ->get('/support')
        ->assertInertia(fn ($page) => $page
            ->component('support/dashboard')
            ->where('auth.roles', ['support'])
            ->where('auth.user.is_staff', true)
            ->has('auth.permissions', count(Role::Support->permissions()))
            ->missing('auth.user.password'));
});
