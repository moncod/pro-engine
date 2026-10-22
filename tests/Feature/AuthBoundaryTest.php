<?php

test('sanctum exposes the csrf initialization cookie endpoint', function () {
    $this->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');
});

test('session cookie defaults are host only http only and same site lax', function () {
    expect(config('session.domain'))->toBeNull()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});

test('authenticated current user requires a session', function () {
    $this->getJson('/api/user')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});
