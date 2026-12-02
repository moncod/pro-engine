<?php

use App\Models\Asset;
use App\Models\Province;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function province(string $code): Province
{
    return Province::query()->create(['code' => $code, 'name' => $code]);
}
function staff(Province $province): User
{
    $permissions = collect(['assets.view', 'assets.create', 'assets.update'])
        ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));
    $role = Role::findOrCreate('staff', 'web');
    $role->syncPermissions($permissions);
    $user = User::query()->create(['name' => 'Staff', 'email' => strtolower($province->code).'@example.test', 'password' => 'test-only', 'province_id' => $province->id, 'active' => true]);
    $user->assignRole($role);

    return $user;
}

test('staff cannot access another province by direct API request', function () {
    $staff = staff($own = province('OWN'));
    $other = province('OTHER');
    $asset = Asset::query()->create(['province_id' => $other->id, 'asset_code' => 'OTHER-1', 'name' => 'Hidden']);
    $this->actingAs($staff)->getJson('/api/v1/assets/'.$asset->id)->assertNotFound();
});

test('validation fails and an allowed asset can be created and read', function () {
    $staff = staff(province('ALLOW'));
    $this->actingAs($staff)->postJson('/api/v1/assets', [])->assertUnprocessable()->assertJsonValidationErrors(['asset_code', 'name']);
    $id = $this->actingAs($staff)->postJson('/api/v1/assets', ['asset_code' => 'ALLOW-1', 'name' => 'Laptop'])->assertCreated()->json('data.id');
    $this->actingAs($staff)->getJson('/api/v1/assets/'.$id)->assertOk()->assertJsonPath('data.asset_code', 'ALLOW-1');
});

test('asset list is filtered paginated and province scoped', function () {
    $own = province('LIST');
    $staff = staff($own);
    Asset::query()->create(['province_id' => $own->id, 'asset_code' => 'MATCH-1', 'name' => 'Matching laptop']);
    Asset::query()->create(['province_id' => $own->id, 'asset_code' => 'OTHER-1', 'name' => 'Printer']);
    Asset::query()->create(['province_id' => province('HIDDEN')->id, 'asset_code' => 'MATCH-2', 'name' => 'Matching hidden']);

    $this->actingAs($staff)->getJson('/api/v1/assets?filter=Matching&page=1')->assertOk()
        ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.asset_code', 'MATCH-1')
        ->assertJsonPath('data.current_page', 1);
});
