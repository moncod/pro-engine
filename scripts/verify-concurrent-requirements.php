<?php

declare(strict_types=1);

use App\Domain\ProjectSpec\ProjectSpecService;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::getDriverName() !== 'pgsql') {
    fwrite(STDERR, "This verification requires PostgreSQL.\n");
    exit(2);
}
if (! function_exists('pcntl_fork')) {
    fwrite(STDERR, "This verification requires the pcntl PHP extension.\n");
    exit(2);
}

$suffix = Str::lower(Str::random(10));
$user = User::query()->create([
    'name' => 'Concurrency verifier',
    'email' => "concurrency-{$suffix}@example.test",
    'password' => Str::random(40),
    'email_verified_at' => now(),
]);
$workspace = Workspace::query()->create(['name' => "Concurrency {$suffix}"]);
$workspace->members()->attach($user, ['roles' => json_encode(['editor'])]);
$project = $workspace->projects()->create(['name' => 'Concurrent identifiers']);

$children = [];
$writers = 4;
for ($index = 0; $index < $writers; $index++) {
    $pid = pcntl_fork();
    if ($pid === -1) {
        throw new RuntimeException('Unable to fork verifier process.');
    }
    if ($pid === 0) {
        try {
            DB::disconnect();
            DB::reconnect();
            app(ProjectSpecService::class)->createRequirement(
                Project::query()->findOrFail($project->id),
                User::query()->findOrFail($user->id),
                [
                    'type' => 'functional', 'origin' => 'user_decision',
                    'title' => "Concurrent requirement {$index}",
                    'statement' => "Writer {$index} creates one requirement.",
                    'acceptance_criteria' => ["Writer {$index} receives a unique code."],
                ],
            );
            exit(0);
        } catch (Throwable $exception) {
            fwrite(STDERR, $exception->getMessage()."\n");
            exit(1);
        }
    }
    $children[] = $pid;
}

$failed = false;
foreach ($children as $pid) {
    pcntl_waitpid($pid, $status);
    $failed = $failed || ! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0;
}

DB::disconnect();
DB::reconnect();
$codes = DB::table('requirements')->where('project_id', $project->id)->orderBy('code')->pluck('code')->all();
$expected = ['FR-001', 'FR-002', 'FR-003', 'FR-004'];
$passed = ! $failed && $codes === $expected;

Workspace::query()->whereKey($workspace->id)->delete();
User::query()->whereKey($user->id)->delete();

if (! $passed) {
    fwrite(STDERR, 'Concurrent allocation failed: '.json_encode($codes)."\n");
    exit(1);
}

fwrite(STDOUT, 'PASS concurrent requirement codes: '.implode(', ', $codes)."\n");
