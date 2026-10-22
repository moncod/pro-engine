<?php

use App\Models\User;

test('the home page is available to guests', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
});

test('the home URL sends an authenticated user directly to the dashboard', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('home'));

    $response->assertRedirect(route('dashboard'));
});
