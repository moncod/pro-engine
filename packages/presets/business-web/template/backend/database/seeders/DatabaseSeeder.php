<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $phnomPenh = Province::query()->create(['code' => 'PP', 'name' => 'Phnom Penh']);
        $siemReap = Province::query()->create(['code' => 'SR', 'name' => 'Siem Reap']);
        User::query()->create(['name' => 'Synthetic Admin', 'email' => 'admin@example.test', 'password' => 'synthetic-test-only', 'role' => 'admin', 'province_id' => $phnomPenh->id]);
        User::query()->create(['name' => 'Synthetic Staff', 'email' => 'staff.pp@example.test', 'password' => 'synthetic-test-only', 'role' => 'staff', 'province_id' => $phnomPenh->id]);
        Asset::query()->create(['province_id' => $phnomPenh->id, 'asset_code' => 'SYN-PP-001', 'name' => 'Synthetic printer']);
        Asset::query()->create(['province_id' => $siemReap->id, 'asset_code' => 'SYN-SR-001', 'name' => 'Synthetic scanner']);
    }
}
