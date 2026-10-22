<?php

use App\Domain\Money\RecordPosOperation;
use App\Models\PosOperation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    DB::table('pos_idempotency_records')->delete();
    DB::table('pos_operations')->delete();
});

afterEach(function (): void {
    DB::table('pos_idempotency_records')->delete();
    DB::table('pos_operations')->delete();
});

test('concurrent identical requests serialize to one committed operation', function (): void {
    $worker = createPosWorker();
    $payload = json_encode(['operation_type' => 'sale', 'amount' => '12.30', 'currency' => 'USD'], JSON_THROW_ON_ERROR);
    $first = new Process([PHP_BINARY, $worker, 'checkout:contention:0001', $payload], base_path(), null, null, 20);
    $second = new Process([PHP_BINARY, $worker, 'checkout:contention:0001', $payload], base_path(), null, null, 20);

    $first->start();
    $second->start();
    $first->wait();
    $second->wait();

    expect($first->isSuccessful())->toBeTrue($first->getErrorOutput())
        ->and($second->isSuccessful())->toBeTrue($second->getErrorOutput())
        ->and(trim($first->getOutput()))->toBe(trim($second->getOutput()))
        ->and(PosOperation::query()->count())->toBe(1)
        ->and(DB::table('pos_idempotency_records')->count())->toBe(1);
});

test('retry after a lost committed response returns the original operation', function (): void {
    $worker = createPosWorker();
    $payload = ['operation_type' => 'sale', 'amount' => '7.25', 'currency' => 'USD'];
    $process = new Process([
        PHP_BINARY, $worker, 'checkout:lost-response:0001',
        json_encode($payload, JSON_THROW_ON_ERROR),
    ], base_path(), null, null, 20);
    $process->mustRun();
    $committedId = trim($process->getOutput());

    $replayed = app(RecordPosOperation::class)->execute('checkout:lost-response:0001', $payload);

    expect($replayed->id)->toBe($committedId)
        ->and(PosOperation::query()->count())->toBe(1)
        ->and(DB::table('pos_idempotency_records')->count())->toBe(1);
});

function createPosWorker(): string
{
    $path = storage_path('framework/testing/pos-operation-worker.php');
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, true);
    }
    file_put_contents($path, <<<'PHP'
<?php
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$payload = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
$result = $app->make(App\Domain\Money\RecordPosOperation::class)->execute($argv[1], $payload);
echo $result->id;
PHP);

    return $path;
}
