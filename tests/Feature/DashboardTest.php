<?php

use App\Models\User;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('dashboard access redirects users without an allowed outlet to login', function (?string $outlet) {
    $user = User::factory()->create(['outlet' => $outlet]);
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertRedirect('/login');
    $this->get(route('orders.export'))->assertRedirect('/login');
})->with([
    'outlet staff' => 'Blok M',
    'user without outlet' => null,
]);

test('admin login redirects to the dashboard', function () {
    $user = User::factory()->create([
        'name' => 'admin-user',
        'outlet' => 'admin',
    ]);

    Livewire::test('login.⚡index')
        ->set('name', $user->name)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('admin login redirects to the dashboard using email', function () {
    $user = User::factory()->create([
        'email' => 'admin@example.com',
        'outlet' => 'admin',
    ]);

    Livewire::test('login.⚡index')
        ->set('email', 'admin@example.com')
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('admin login redirects to the dashboard using name', function () {
    $user = User::factory()->create([
        'name' => 'admin-user',
        'outlet' => 'admin',
    ]);

    Livewire::test('login.⚡index')
        ->set('email', 'admin-user')
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('name containing at sign can be used to login', function () {
    $user = User::factory()->create([
        'name' => 'admin@example.com',
        'email' => 'different@example.com',
        'outlet' => 'admin',
    ]);

    Livewire::test('login.⚡index')
        ->set('email', 'admin@example.com')
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('key generator accounts only access the key generator dashboard section', function () {
    $user = User::factory()->create(['outlet' => User::OUTLET_KEY_GENERATOR]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('data-dashboard-section="key-generator"', false)
        ->assertSee('data-permission-key="dashboard.key-generator"', false)
        ->assertDontSee('Visitor & product performance')
        ->assertDontSee('Orders Table');

    $this->get(route('orders.export'))->assertRedirect(route('dashboard'));
    $this->get(route('machines'))->assertRedirect(route('dashboard'));
    $this->get(route('store'))->assertRedirect(route('dashboard'));
});

test('key generator login redirects to its isolated dashboard section', function () {
    $user = User::factory()->create([
        'name' => 'key-generator-user',
        'outlet' => User::OUTLET_KEY_GENERATOR,
    ]);

    Livewire::test('login.⚡index')
        ->set('name', $user->name)
        ->set('password', 'password')
        ->call('authenticate')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('admins see the generator below visitor and product performance', function () {
    $user = User::factory()->create(['outlet' => 'admin']);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertSeeInOrder([
        'Visitor & product performance',
        'Manual code generator',
    ]);
});

test('marketing accounts cannot access the manual code generator', function () {
    $user = User::factory()->create(['outlet' => 'marketing']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('Visitor & product performance')
        ->assertDontSee('data-dashboard-section="key-generator"', false);

    $this->post(route('dashboard.key-generator.store'), [
        'print_type' => '104',
        'print_count' => 1,
    ])
        ->assertForbidden();
});
