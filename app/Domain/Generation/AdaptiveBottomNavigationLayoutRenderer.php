<?php

namespace App\Domain\Generation;

use App\Domain\ProjectSpec\CanonicalJson;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class AdaptiveBottomNavigationLayoutRenderer implements LayoutPresetRenderer
{
    public const ID = 'adaptive-bottom-navigation';

    public const VERSION = '1.0.0';

    public function id(): string
    {
        return self::ID;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public function apply(array $files, bool $restrictedValidation = false): array
    {
        if (! isset($files['generation-manifest.json'], $files['backend/openapi.json'])) {
            throw new PresetValidationException(['Generated artifact is missing its manifest or shared API contract.']);
        }

        $mobileRoot = base_path(
            'packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/'.self::VERSION.'/src/mobile',
        );
        foreach ($this->sourceFiles($mobileRoot, ['.dart_tool/', 'build/']) as $path => $bytes) {
            $files['mobile/'.$path] = $bytes;
        }
        $backendRoot = base_path(
            'packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/'.self::VERSION.'/src/backend',
        );
        foreach ($this->sourceFiles($backendRoot) as $path => $bytes) {
            $files['backend/'.$path] = $bytes;
        }
        $routeImport = "use App\\Http\\Controllers\\Api\\V1\\AssetController;\n";
        if (! str_contains($files['backend/routes/api.php'], $routeImport)) {
            throw new PresetValidationException(['Generated API routes are incompatible.']);
        }
        $files['backend/routes/api.php'] = str_replace(
            $routeImport,
            $routeImport."use App\\Http\\Controllers\\Api\\V1\\MobileSessionController;\n",
            $files['backend/routes/api.php'],
        );
        $files['backend/routes/api.php'] = rtrim($files['backend/routes/api.php']).<<<'PHP'


Route::post('/v1/mobile/session', [MobileSessionController::class, 'store'])
    ->middleware('throttle:login');
Route::prefix('v1/mobile')->middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/devices', [MobileSessionController::class, 'index']);
    Route::delete('/session', [MobileSessionController::class, 'destroy']);
    Route::delete('/devices/{token}', [MobileSessionController::class, 'revoke']);
});
PHP;
        $files['backend/routes/api.php'] .= "\n";
        $migrationPath = 'backend/database/migrations/2026_01_01_000002_create_authorization_and_audit_tables.php';
        $needle = "            \$table->text('abilities')->nullable();\n";
        if (! str_contains($files[$migrationPath] ?? '', $needle)) {
            throw new PresetValidationException(['Generated Sanctum token migration is incompatible.']);
        }
        $files[$migrationPath] = str_replace($needle, $needle
            ."            \$table->string('device_id_hash', 64)->nullable()->index();\n"
            ."            \$table->string('device_name', 120)->nullable();\n", $files[$migrationPath]);

        $openApi = json_decode($files['backend/openapi.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($openApi) || ! is_array($openApi['paths'] ?? null)) {
            throw new PresetValidationException(['Generated OpenAPI contract is malformed.']);
        }
        $openApi['paths'] = array_merge($this->mobileOpenApiPaths(), $openApi['paths']);
        $contract = CanonicalJson::encode($openApi);
        $files['backend/openapi.json'] = json_encode(
            $openApi,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n";
        $files['web/src/api/openapi-digest.ts'] = "export const openApiSha256 = '".hash('sha256', $contract)."' as const;\n";
        $files['mobile/openapi.json'] = $files['backend/openapi.json'];

        $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['Generated manifest is malformed.']);
        }
        $manifest['openapi_sha256'] = hash('sha256', $contract);
        $manifest['layout_presets'] = array_values(array_filter([
            $manifest['layout_preset'] ?? null,
            [
                'surface' => 'flutter_mobile',
                'id' => self::ID,
                'version' => self::VERSION,
                'lifecycle' => $restrictedValidation ? 'validating' : 'supported',
                'validation_scope' => $restrictedValidation ? 'restricted_synthetic' : 'ordinary_approved',
                'evidence' => $restrictedValidation ? 'not_run' : 'passed',
            ],
        ]));
        unset($manifest['layout_preset'], $files['generation-manifest.json']);
        ksort($files, SORT_STRING);
        $manifest['files'] = collect($files)->map(fn (string $bytes, string $path): array => [
            'path' => $path,
            'sha256' => hash('sha256', $bytes),
        ])->values()->all();
        $files['generation-manifest.json'] = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n";
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param  list<string>  $excludedPrefixes
     * @return array<string, string>
     */
    private function sourceFiles(string $root, array $excludedPrefixes = []): array
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $root,
            RecursiveDirectoryIterator::SKIP_DOTS,
        ));
        $sources = [];
        foreach ($iterator as $source) {
            if (! $source->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', substr($source->getPathname(), strlen($root) + 1));
            if (collect($excludedPrefixes)->contains(fn (string $prefix): bool => str_starts_with($path, $prefix))) {
                continue;
            }
            $bytes = file_get_contents($source->getPathname());
            if ($bytes === false) {
                throw new PresetValidationException(["Versioned source {$path} could not be read."]);
            }
            $sources[$path] = $bytes;
        }
        ksort($sources, SORT_STRING);

        return $sources;
    }

    /** @return array<string, mixed> */
    private function mobileOpenApiPaths(): array
    {
        return [
            '/api/v1/mobile/session' => [
                'post' => [
                    'operationId' => 'createMobileSession',
                    'security' => [],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['email', 'password', 'device_id', 'device_name'],
                        'properties' => [
                            'email' => ['type' => 'string', 'format' => 'email'],
                            'password' => ['type' => 'string', 'format' => 'password'],
                            'device_id' => ['type' => 'string', 'format' => 'uuid'],
                            'device_name' => ['type' => 'string', 'maxLength' => 120],
                            'mfa_code' => ['type' => 'string', 'minLength' => 6, 'maxLength' => 6],
                        ],
                    ]]]],
                    'responses' => [
                        '201' => ['description' => 'Expiring device-bound bearer token issued'],
                        '422' => ['description' => 'Invalid credentials, device metadata, or MFA code'],
                        '429' => ['description' => 'Rate limited'],
                    ],
                ],
                'delete' => [
                    'operationId' => 'deleteCurrentMobileSession',
                    'responses' => ['200' => ['description' => 'Current mobile token revoked'], '401' => ['description' => 'Unauthenticated']],
                ],
            ],
            '/api/v1/mobile/devices' => ['get' => [
                'operationId' => 'listMobileDevices',
                'responses' => ['200' => ['description' => 'Authenticated user device tokens'], '401' => ['description' => 'Unauthenticated']],
            ]],
            '/api/v1/mobile/devices/{token}' => ['delete' => [
                'operationId' => 'revokeMobileDevice',
                'parameters' => [['name' => 'token', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                'responses' => ['200' => ['description' => 'Owned device token revoked'], '404' => ['description' => 'Device token not found']],
            ]],
        ];
    }
}
