<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;

function posOperator(): User
{
    $user = User::query()->create(['name' => 'POS Operator', 'email' => 'pos@example.test', 'password' => 'test-only']);
    $user->givePermissionTo(Permission::findOrCreate('pos.operate', 'web'));

    return $user;
}

test('authorized POS API preserves decimal strings and idempotent replay', function (): void {
    $user = posOperator();
    $payload = ['operation_type' => 'sale', 'amount' => '10.10', 'currency' => 'USD'];
    $headers = ['Idempotency-Key' => 'api:terminal-1:0001'];

    $first = $this->actingAs($user)->postJson('/api/v1/pos/operations', $payload, $headers)
        ->assertCreated()->assertJsonPath('data.amount', '10.10');
    $this->actingAs($user)->postJson('/api/v1/pos/operations', $payload, $headers)
        ->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));
    $this->actingAs($user)->postJson('/api/v1/pos/operations', [...$payload, 'amount' => '10.11'], $headers)
        ->assertConflict();
});

test('POS API requires permission key and decimal-string input', function (): void {
    $user = User::query()->create(['name' => 'No POS', 'email' => 'no-pos@example.test', 'password' => 'test-only']);
    $payload = ['operation_type' => 'sale', 'amount' => '10.10', 'currency' => 'USD'];
    $this->actingAs($user)->postJson('/api/v1/pos/operations', $payload, ['Idempotency-Key' => 'api:no-pos:0001'])
        ->assertForbidden();
    $user = posOperator();
    $this->actingAs($user)->postJson('/api/v1/pos/operations', $payload)->assertUnprocessable();
    $this->actingAs($user)->postJson('/api/v1/pos/operations', [...$payload, 'amount' => 10.10], ['Idempotency-Key' => 'api:float:0001'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
});

test('authorized POS operator can open the bilingual-capable work surface', function (): void {
    $this->actingAs(posOperator())->get('/pos')->assertOk();
});
