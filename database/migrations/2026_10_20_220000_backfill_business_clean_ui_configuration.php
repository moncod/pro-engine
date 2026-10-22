<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('project_spec_drafts')
            ->orderBy('id')
            ->chunkById(100, function ($drafts): void {
                $projectNames = DB::table('projects')
                    ->whereIn('id', $drafts->pluck('project_id'))
                    ->pluck('name', 'id');

                foreach ($drafts as $draft) {
                    $stack = json_decode((string) $draft->stack, true);
                    if (! is_array($stack)
                        || ($stack['selected_preset'] ?? null) !== 'business-web-laravel-vue-pg'
                        || is_array($stack['ui_configuration'] ?? null)) {
                        continue;
                    }

                    $stack['preset_version'] = '0.1.2';
                    $stack['ui_configuration'] = [
                        'layout' => 'top-navigation',
                        'primary_color' => '#087f5b',
                        'brand_name' => (string) ($projectNames[$draft->project_id] ?? 'Business application'),
                        'logo' => null,
                        'appearance' => 'light',
                        'density' => 'comfortable',
                        'languages' => ['en', 'km'],
                    ];

                    DB::table('project_spec_drafts')->where('id', $draft->id)->update([
                        'stack' => json_encode($stack, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
                }
            }, 'id');
    }

    public function down(): void
    {
        // Approved snapshots remain immutable. Draft backfills are intentionally
        // retained because removing them would discard reviewed UI configuration.
    }
};
