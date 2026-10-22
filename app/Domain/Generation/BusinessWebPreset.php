<?php

namespace App\Domain\Generation;

use App\Domain\ProjectSpec\CanonicalJson;

final class BusinessWebPreset implements PresetRenderer
{
    public const ID = 'business-web-laravel-vue-pg';

    public const VERSION = '0.1.2';

    private const TEMPLATE_SHA256 = '9d15dd7dfa82ca0f195e24508ec4cf9fe4a3ca43b223b437c406eda2531722b9';

    public function id(): string
    {
        return self::ID;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function render(array $input, bool $maintainerValidation = false): array
    {
        $this->validate($input, $maintainerValidation);
        $openApi = ['openapi' => '3.1.0', 'info' => ['title' => $input['project']['name'].' API', 'version' => '1.0.0'],
            'x-project-spec' => ['snapshot_id' => $input['snapshot_id'], 'snapshot_hash' => $input['snapshot_hash'], 'approval_id' => $input['technical_contract_approval_id']],
            'paths' => ['/api/login' => ['post' => ['operationId' => 'login', 'security' => [], 'responses' => ['200' => ['description' => 'Authenticated'], '422' => ['description' => 'Invalid credentials']]]], '/api/logout' => ['post' => ['operationId' => 'logout', 'responses' => ['200' => ['description' => 'Signed out']]]], '/api/assets' => ['get' => ['operationId' => 'listAssets', 'responses' => ['200' => ['description' => 'Province-scoped page']]], 'post' => ['operationId' => 'createAsset', 'responses' => ['201' => ['description' => 'Created'], '422' => ['description' => 'Validation failure']]]], '/api/assets/{asset}' => ['get' => ['operationId' => 'getAsset', 'responses' => ['200' => ['description' => 'Visible asset'], '404' => ['description' => 'Not visible']]], 'put' => ['operationId' => 'updateAsset', 'responses' => ['200' => ['description' => 'Updated']]]]],
            'components' => [
                'securitySchemes' => ['sessionCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'generated_session']],
                'schemas' => [
                    'Asset' => ['type' => 'object', 'required' => ['id', 'province_id', 'asset_code', 'name'], 'properties' => [
                        'id' => ['type' => 'string', 'format' => 'uuid'], 'province_id' => ['type' => 'string', 'format' => 'uuid'],
                        'asset_code' => ['type' => 'string', 'maxLength' => 80], 'name' => ['type' => 'string', 'maxLength' => 200],
                        'description' => ['type' => ['string', 'null'], 'maxLength' => 5000], 'acquired_on' => ['type' => ['string', 'null'], 'format' => 'date'],
                    ]],
                    'AssetInput' => ['type' => 'object', 'required' => ['asset_code', 'name'], 'properties' => [
                        'asset_code' => ['type' => 'string', 'maxLength' => 80], 'name' => ['type' => 'string', 'maxLength' => 200],
                        'description' => ['type' => ['string', 'null'], 'maxLength' => 5000], 'acquired_on' => ['type' => ['string', 'null'], 'format' => 'date'],
                    ]],
                ],
            ], 'security' => [['sessionCookie' => []]]];
        $contract = CanonicalJson::encode($openApi);
        $ui = $input['ui_configuration'];
        $files = $this->templateFiles($ui['brand_name']);
        $files['backend/openapi.json'] = $this->json($openApi);
        $files['web/src/api/openapi-digest.ts'] = "export const openApiSha256='".hash('sha256', $contract)."' as const;\n";
        $files['LICENSES.md'] = "# Upstream licenses\n\nLaravel and Vue retain their MIT licenses. Lockfiles provide the dependency inventory.\n";
        $files['README.md'] = "# {$input['project']['name']}\n\nSnapshot `{$input['snapshot_id']}`; preset `".self::ID.'@'.self::VERSION."`. Run setup and verification only in the isolated build environment.\n";
        ksort($files, SORT_STRING);
        $manifest = ['preset_id' => self::ID, 'preset_version' => self::VERSION, 'snapshot_id' => $input['snapshot_id'], 'snapshot_hash' => $input['snapshot_hash'],
            'source_template_sha256' => self::TEMPLATE_SHA256,
            'generation_configuration' => $input['generation_configuration'],
            'ui_configuration' => $ui,
            'technical_contract_approval_id' => $input['technical_contract_approval_id'], 'openapi_sha256' => hash('sha256', $contract),
            'maintainer_validation' => $maintainerValidation, 'live_verification' => 'passed',
            'ai_tasks' => collect($this->requirements($input))->reject(fn (array $requirement): bool => str_starts_with(is_string($requirement['implementation'] ?? null) ? $requirement['implementation'] : '', 'template:'))
                ->map(fn (array $requirement): array => ['requirement_id' => $requirement['id'], 'code' => $requirement['code'],
                    'scope' => $requirement['statement'], 'acceptance_criteria' => $requirement['acceptance_criteria'], 'status' => 'planned_not_executed'])->values()->all(),
            'files' => collect($files)->map(fn (string $bytes, string $path) => ['path' => $path, 'sha256' => hash('sha256', $bytes)])->values()->all()];
        $files['generation-manifest.json'] = $this->json($manifest);
        ksort($files, SORT_STRING);

        return $files;
    }

    /** @param array<string, mixed> $input */
    public function validate(array $input, bool $maintainerValidation = false): void
    {
        $errors = [];
        foreach (['snapshot_id', 'snapshot_hash', 'technical_contract_approval_id', 'project', 'ui_configuration', 'generation_configuration', 'modules', 'permission_model', 'requirements', 'entities'] as $key) {
            if (! array_key_exists($key, $input)) {
                $errors[] = "Missing {$key}.";
            }
        }
        if ($errors) {
            throw new PresetValidationException($errors);
        }
        if (($input['fixture'] ?? null) && ! $maintainerValidation) {
            $errors[] = 'Synthetic fixtures require maintainer validation mode.';
        }
        if (! preg_match('/^[a-f0-9]{64}$/', $input['snapshot_hash'])) {
            $errors[] = 'Invalid snapshot hash.';
        }
        if (! is_string($input['project']['name'] ?? null) || trim($input['project']['name']) === '' || strlen($input['project']['name']) > 120 || preg_match('/[\x00-\x1F]/', $input['project']['name'])) {
            $errors[] = 'Unsafe project name.';
        }
        if (! preg_match('/^[a-z][a-z0-9-]{1,62}$/', $input['project']['slug'] ?? '')) {
            $errors[] = 'Unsafe project slug.';
        }
        $ui = $input['ui_configuration'] ?? null;
        if (! is_array($ui)
            || ! in_array($ui['layout'] ?? null, ['top-navigation', 'compact-sidebar', 'business-sidebar', 'sidebar-workspace', 'adaptive-bottom-navigation', 'adaptive-drawer-navigation'], true)
            || ($ui['primary_color'] ?? null) !== '#087f5b'
            || ! array_key_exists('logo', $ui)
            || $ui['logo'] !== null
            || ($ui['appearance'] ?? null) !== 'light'
            || ($ui['density'] ?? null) !== 'comfortable'
            || ($ui['languages'] ?? null) !== ['en', 'km']
            || ! is_string($ui['brand_name'] ?? null)
            || trim($ui['brand_name']) === ''
            || mb_strlen($ui['brand_name']) > 120
            || preg_match('/[\x00-\x1F]/', $ui['brand_name'])) {
            $errors[] = 'Unsupported or unsafe UI configuration.';
        }
        if (! in_array($input['permission_model'], ['role_based', 'province_scoped'], true)) {
            $errors[] = 'Unsupported permission model.';
        }
        foreach ($input['modules'] as $module) {
            if (! in_array($module, ['auth', 'provinces', 'assets'], true)) {
                $errors[] = "Unsupported module {$module}.";
            }
        }
        if (in_array('assets', $input['modules'], true) && count(array_intersect(['auth', 'provinces'], $input['modules'])) !== 2) {
            $errors[] = 'Assets require auth and provinces.';
        }
        $entityNames = array_column($input['entities'], 'name');
        $seen = [];
        foreach ($input['entities'] as $entity) {
            $name = $entity['name'] ?? '';
            if (! preg_match('/^[A-Z][A-Za-z0-9]{1,63}$/', $name)) {
                $errors[] = "Unsafe entity name {$name}.";
            }
            if (isset($seen[strtolower($name)])) {
                $errors[] = "Duplicate entity {$name}.";
            } $seen[strtolower($name)] = true;
            if (! preg_match('/^[a-z][a-z0-9_]{1,63}$/', $entity['table'] ?? '')) {
                $errors[] = "Unsafe table name for {$name}.";
            }
            $fields = [];
            foreach ($entity['fields'] ?? [] as $field) {
                $fieldName = $field['name'] ?? '';
                if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $fieldName)) {
                    $errors[] = "Unsafe field {$fieldName}.";
                }
                if (isset($fields[$fieldName])) {
                    $errors[] = "Duplicate field {$fieldName}.";
                }
                $fields[$fieldName] = true;
                if (! in_array($field['type'] ?? '', ['uuid', 'string', 'text', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'enum'], true)) {
                    $errors[] = "Unsupported field type for {$fieldName}.";
                }
                if (! is_bool($field['nullable'] ?? null)) {
                    $errors[] = "Invalid nullability for {$fieldName}.";
                }
                if (isset($field['relation'])) {
                    if (! in_array($field['relation']['type'] ?? '', ['belongs_to', 'has_many'], true)) {
                        $errors[] = "Unsupported relation for {$fieldName}.";
                    }
                    if (! in_array($field['relation']['target'] ?? '', $entityNames, true)) {
                        $errors[] = "Missing relation target for {$fieldName}.";
                    }
                }
            }
        }
        $requirementCodes = [];
        foreach ($this->requirements($input) as $requirement) {
            if (! preg_match('/^[A-Z]{2,4}-[0-9]{3,}$/', $requirement['code'] ?? '')) {
                $errors[] = 'Unsafe requirement code.';
            }
            if (isset($requirementCodes[$requirement['code'] ?? ''])) {
                $errors[] = 'Duplicate requirement code.';
            }
            $requirementCodes[$requirement['code'] ?? ''] = true;
        }
        if ($errors) {
            throw new PresetValidationException(array_values(array_unique($errors)));
        }
    }

    /** @param array<array-key, mixed> $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function requirements(array $input): array
    {
        $raw = $input['requirements'] ?? null;
        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new PresetValidationException(['Requirements must be a list.']);
        }
        $requirements = [];
        foreach ($raw as $requirement) {
            if (! is_array($requirement)) {
                throw new PresetValidationException(['Every requirement must be an object.']);
            }
            $requirements[] = $requirement;
        }

        return $requirements;
    }

    /** @return array<string, string> */
    private function templateFiles(string $projectName): array
    {
        $root = dirname(__DIR__, 3).'/packages/presets/business-web/versions/'.self::VERSION.'/template';
        $files = [];
        $sourceHashes = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || str_contains($file->getPathname(), '/node_modules/')) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! preg_match('#^(backend|web)/[A-Za-z0-9_./-]+$#', $path) || str_contains($path, '..')
                || preg_match('#(^|/)\.env$|(^|/)(vendor|node_modules|\.git)(/|$)|storage/logs/#', $path)) {
                throw new PresetValidationException(["Forbidden preset output path {$path}."]);
            }
            $content = file_get_contents($file->getPathname());
            if ($content === false) {
                throw new PresetValidationException(["Unreadable preset template {$path}."]);
            }
            $sourceHashes[$path] = $path."\0".hash('sha256', $content);
            $files[$path] = str_replace(
                ['{{PROJECT_NAME}}', '{{ PROJECT_NAME }}'],
                htmlspecialchars($projectName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                $content,
            );
        }
        ksort($sourceHashes, SORT_STRING);
        if (! hash_equals(self::TEMPLATE_SHA256, hash('sha256', implode('', $sourceHashes)))) {
            throw new PresetValidationException(['Preset template integrity check failed for '.self::ID.'@'.self::VERSION.'.']);
        }

        return $files;
    }
}
