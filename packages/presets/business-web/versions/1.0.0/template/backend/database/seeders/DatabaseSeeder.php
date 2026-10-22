<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $phnomPenh = Province::query()->create(['code' => 'PP', 'name' => 'Phnom Penh']);
        $siemReap = Province::query()->create(['code' => 'SR', 'name' => 'Siem Reap']);
        $permissions = collect(['assets.view', 'assets.view-all', 'assets.create', 'assets.update', 'operations.view'])
            ->mapWithKeys(fn (string $name): array => [$name => Permission::findOrCreate($name, 'web')]);
        $adminRole = Role::findOrCreate('admin', 'web');
        $adminRole->syncPermissions($permissions->values());
        $staffRole = Role::findOrCreate('staff', 'web');
        $staffRole->syncPermissions($permissions->except(['assets.view-all', 'operations.view'])->values());
        $admin = User::query()->create(['name' => 'Synthetic Admin', 'email' => 'admin@example.test', 'password' => 'synthetic-test-only', 'province_id' => $phnomPenh->id]);
        $admin->assignRole($adminRole);
        $staff = User::query()->create(['name' => 'Synthetic Staff', 'email' => 'staff.pp@example.test', 'password' => 'synthetic-test-only', 'province_id' => $phnomPenh->id]);
        $staff->assignRole($staffRole);
        Asset::query()->create(['province_id' => $phnomPenh->id, 'asset_code' => 'SYN-PP-001', 'name' => 'Synthetic printer']);
        Asset::query()->create(['province_id' => $siemReap->id, 'asset_code' => 'SYN-SR-001', 'name' => 'Synthetic scanner']);
    }
}
