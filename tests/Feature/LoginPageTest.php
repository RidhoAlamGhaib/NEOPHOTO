<?php

use App\Models\User;
use Livewire\Livewire;

test('the login page shows the photo strip form', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Cheese! Masuk dulu')
        ->assertSee('wire:model="email"', false)
        ->assertSee('wire:model="password"', false)
        ->assertSee('Lupa password? Hubungi superadmin.')
        ->assertDontSee('Copyright © 2020')
        ->assertDontSee('mdbcdn.b-cdn.net');
});

test('a wrong password says so on the form', function () {
    User::factory()->create(['name' => 'kasir-blokm', 'outlet' => 'Blok M']);

    Livewire::test('login.⚡index')
        ->set('email', 'kasir-blokm')
        ->set('password', 'salah-banget')
        ->call('authenticate')
        ->assertHasErrors(['email'])
        ->assertSee('Email/nama atau password salah.');

    $this->assertGuest();
});

test('an empty login asks for the email or name', function () {
    Livewire::test('login.⚡index')
        ->set('password', 'apa-saja')
        ->call('authenticate')
        ->assertHasErrors(['email'])
        ->assertSee('Email atau nama wajib diisi.');
});
