<?php

use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

function ledgerUser(array $permissions): User
{
    $user = User::query()->create([
        'name' => 'Ledger test user',
        'email' => Str::uuid().'@example.test',
        'password' => 'synthetic-test-only',
        'active' => true,
    ]);
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

test('ledger API enforces permission maker checker close reversal and exact reconciliation', function (): void {
    $maker = ledgerUser(['ledger.view', 'ledger.create', 'ledger.reverse', 'ledger.close']);
    $checker = ledgerUser(['ledger.view', 'ledger.approve']);
    $payload = [
        'business_date' => '2026-10-20', 'currency' => 'USD', 'debit_account' => 'CASH',
        'credit_account' => 'SALES', 'amount' => '10.10',
    ];
    $draft = $this->actingAs($maker)->postJson('/api/v1/ledger/journals', $payload)
        ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data');
    $this->actingAs($maker)->postJson("/api/v1/ledger/journals/{$draft['id']}/approve")
        ->assertForbidden();
    $this->actingAs($checker)->postJson("/api/v1/ledger/journals/{$draft['id']}/approve")
        ->assertOk()->assertJsonPath('data.status', 'posted');
    $this->actingAs($maker)->getJson('/api/v1/ledger/reconciliation?business_date=2026-10-20&currency=USD')
        ->assertOk()->assertJsonPath('data.net', '0.00')->assertJsonPath('data.reconciled', true);
    $this->actingAs($maker)->postJson('/api/v1/ledger/close', ['business_date' => '2026-10-20'])
        ->assertOk()->assertJsonPath('data.closed_through', '2026-10-20');
    $this->actingAs($maker)->postJson("/api/v1/ledger/journals/{$draft['id']}/reverse", [
        'checker_id' => $checker->id, 'business_date' => '2026-10-21',
    ])->assertCreated()->assertJsonPath('data.reversal_of_id', $draft['id']);
});

test('ledger API rejects unauthorized unbalanced invalid and self-check operations', function (): void {
    $outsider = ledgerUser([]);
    $maker = ledgerUser(['ledger.create', 'ledger.approve']);
    $this->actingAs($outsider)->getJson('/api/v1/ledger/journals')->assertForbidden();
    $this->actingAs($maker)->postJson('/api/v1/ledger/journals', [
        'business_date' => '2026-10-20', 'currency' => 'USD', 'debit_account' => 'CASH',
        'credit_account' => 'CASH', 'amount' => '1.005',
    ])->assertUnprocessable();
    $draft = $this->actingAs($maker)->postJson('/api/v1/ledger/journals', [
        'business_date' => '2026-10-20', 'currency' => 'USD', 'debit_account' => 'CASH',
        'credit_account' => 'SALES', 'amount' => '1.00',
    ])->assertCreated()->json('data');
    $this->actingAs($maker)->postJson("/api/v1/ledger/journals/{$draft['id']}/approve")
        ->assertUnprocessable()->assertJsonPath('message', 'A different checker must approve a draft journal.');
});
