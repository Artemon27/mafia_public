<?php

use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('guests can visit the home page', function () {
    $this->get('/')->assertOk();
});

test('authenticated users are redirected to games lobby', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/')->assertRedirect('/games');
});
