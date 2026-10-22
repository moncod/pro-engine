<?php

namespace App\Domain\Generation;

use App\Domain\ProjectSpec\CanonicalJson;
use App\Domain\ProjectSpec\FinancialPolicy;

final class Tor2BuildStandardV1Preset implements PresetRenderer
{
    public const ID = BusinessWebPreset::ID;

    public const VERSION = '1.0.0';

    public function __construct(private readonly BusinessWebPreset $legacyBasis) {}

    public function id(): string
    {
        return self::ID;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /** @param array<string, mixed> $input */
    public function validate(array $input, bool $maintainerValidation = false): void
    {
        if (($input['fixture'] ?? null) && ! $maintainerValidation) {
            throw new PresetValidationException(['Synthetic fixtures require maintainer validation mode.']);
        }
        $profile = $input['generation_configuration']['standard_profile'] ?? null;
        if (! is_array($profile)
            || ($profile['id'] ?? null) !== 'tor2build-standard'
            || ($profile['version'] ?? null) !== self::VERSION) {
            throw new PresetValidationException(['The v1 renderer requires the exact tor2build-standard@1.0.0 configuration.']);
        }
        $this->legacyBasis->validate($input, true);
        $branding = $input['ui_configuration']['branding'] ?? null;
        if (! is_array($branding)
            || array_keys($branding) !== ['name', 'logo']
            || ($branding['name'] ?? null) !== ($input['ui_configuration']['brand_name'] ?? null)
            || ! array_key_exists('logo', $branding)
            || $branding['logo'] !== null) {
            throw new PresetValidationException(['The v1 renderer requires exact supported text-branding configuration.']);
        }
        $navigation = $input['ui_configuration']['navigation'] ?? null;
        $labels = is_array($navigation) && is_array($navigation['home_destination']['labels'] ?? null)
            ? $navigation['home_destination']['labels'] : null;
        $englishLabel = $labels['en'] ?? null;
        $khmerLabel = $labels['km'] ?? null;
        $layout = $input['ui_configuration']['layout'] ?? null;
        $navigationSurface = match ($layout) {
            'top-navigation', 'sidebar-workspace' => 'web_portal',
            'adaptive-bottom-navigation', 'adaptive-drawer-navigation' => 'flutter_mobile',
            default => 'web_administration',
        };
        $expectedNavigation = [
            'version' => '1.0.0',
            'surface' => $navigationSurface,
            'home_destination' => [
                'id' => 'assets',
                'route' => '/assets',
                'labels' => ['en' => $englishLabel, 'km' => $khmerLabel],
                'visible_to' => ['admin', 'staff'],
            ],
            'primary_items' => [],
            'utility_actions' => [
                ['id' => 'language_switcher', 'visible_to' => ['admin', 'staff']],
                ['id' => 'sign_out', 'visible_to' => ['admin', 'staff']],
            ],
        ];
        if (! $this->validNavigationLabel($englishLabel)
            || ! $this->validNavigationLabel($khmerLabel)
            || $navigation !== $expectedNavigation) {
            throw new PresetValidationException(['The v1 renderer requires the exact supported navigation contract.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function render(array $input, bool $maintainerValidation = false): array
    {
        $this->validate($input, $maintainerValidation);
        $navigationLabels = $input['ui_configuration']['navigation']['home_destination']['labels'];
        $basis = $this->legacyBasis->render($input, true);
        $manifest = json_decode($basis['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        $openApi = json_decode($basis['backend/openapi.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['The provisional v1 generation manifest is malformed.']);
        }
        if (! is_array($openApi)) {
            throw new PresetValidationException(['The provisional v1 OpenAPI contract is malformed.']);
        }
        $openApi['paths'] = [
            '/api/v1/user' => ['get' => ['operationId' => 'currentUser', 'responses' => ['200' => ['description' => 'Authenticated user'], '401' => ['description' => 'Unauthenticated']]]],
            '/api/v1/assets' => [
                'get' => ['operationId' => 'listAssets', 'parameters' => [
                    ['name' => 'filter', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 200]],
                    ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                ], 'responses' => ['200' => ['description' => 'Authorized province-scoped page']]],
                'post' => ['operationId' => 'createAsset', 'responses' => ['201' => ['description' => 'Created'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Validation failure']]],
            ],
            '/api/v1/assets/{asset}' => [
                'get' => ['operationId' => 'getAsset', 'responses' => ['200' => ['description' => 'Visible asset'], '404' => ['description' => 'Not visible']]],
                'put' => ['operationId' => 'updateAsset', 'responses' => ['200' => ['description' => 'Updated'], '404' => ['description' => 'Not visible'], '422' => ['description' => 'Validation failure']]],
            ],
        ];
        $openApi['components']['securitySchemes'] = [
            'sanctumToken' => ['type' => 'http', 'scheme' => 'bearer'],
            'statefulSession' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'generated_session'],
        ];
        $openApi['security'] = [['sanctumToken' => []], ['statefulSession' => []]];
        $files = $this->templateFiles(
            (string) $input['ui_configuration']['brand_name'],
            (string) $navigationLabels['en'],
            (string) $navigationLabels['km'],
        );
        $monetaryEnabled = $this->capabilityEnabled($input, 'monetary_operations');
        $ledgerEnabled = $this->capabilityEnabled($input, 'accounting_ledger');
        if ($monetaryEnabled || $ledgerEnabled) {
            $policy = $input['generation_configuration']['financial_policy'] ?? null;
            if (! is_array($policy)) {
                throw new PresetValidationException(['Restricted financial validation requires an exact financial policy.']);
            }
            app(FinancialPolicy::class)->validate(
                $policy,
                (string) ($input['generation_configuration']['business_timezone'] ?? ''),
            );
            $scopes = array_values(array_filter([
                $monetaryEnabled ? 'monetary_operations' : null,
                $ledgerEnabled ? 'accounting_ledger' : null,
            ]));
            foreach ($this->financialSourceFiles($scopes) as $path => $bytes) {
                $files['backend/'.$path] = $bytes;
            }
            $this->declareMonetaryDependency($files);
            if ($monetaryEnabled) {
                $this->applyPosSurface($files, $openApi);
                $manifest['capability_extensions'][] = [
                    'id' => 'monetary-operations', 'version' => '1.0.0',
                    'lifecycle' => 'supported', 'validation_scope' => 'verified_pos_api_ui',
                ];
            }
            if ($ledgerEnabled) {
                $this->applyLedgerSurface($files, $openApi);
                $manifest['capability_extensions'][] = [
                    'id' => 'accounting-ledger', 'version' => '1.0.0',
                    'lifecycle' => 'supported', 'validation_scope' => 'verified_ledger_api_ui',
                ];
            }
        }
        $contract = CanonicalJson::encode($openApi);
        $files['backend/openapi.json'] = json_encode($openApi, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $files['web/src/api/openapi-digest.ts'] = "export const openApiSha256 = '".hash('sha256', $contract)."' as const;\n";
        $manifest['preset_id'] = self::ID;
        $manifest['preset_version'] = self::VERSION;
        $manifest['standard_profile'] = ['id' => 'tor2build-standard', 'version' => self::VERSION];
        $manifest['profile_lifecycle'] = 'supported';
        $manifest['live_verification'] = 'passed';
        $manifest['openapi_sha256'] = hash('sha256', $contract);
        $manifest['provisional_template_basis'] = null;
        $files['README.md'] = "# {$input['project']['name']}\n\n"
            .'Generated with `'.self::ID.'@'.self::VERSION."` and `tor2build-standard@1.0.0`.\n\n"
            .'Status: SUPPORTED. This Inertia/Vue I18n modular-monolith baseline passed the profile promotion gates recorded in the preset evidence. Application-specific readiness still depends on its own conformance report.'."\n\n"
            ."## Start locally\n\nCopy `.env.example` to `.env`, replace all local secrets, then follow `docs/en/handover.md` or `docs/km/handover.md`. Never reuse synthetic fixture credentials in a deployed environment.\n\n"
            ."## Contracts and evidence\n\nThe API contract is `backend/openapi.json`; the reviewable client collection is under `bruno/`; exact inputs and file hashes are in `generation-manifest.json`. Verification and conformance reports in an export apply only to the exact recorded artifact revision.\n";
        $manifest['files'] = collect($files)->map(fn (string $bytes, string $path): array => ['path' => $path, 'sha256' => hash('sha256', $bytes)])->values()->all();
        $files['generation-manifest.json'] = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        ksort($files, SORT_STRING);

        return $files;
    }

    /** @param array<string, mixed> $input */
    private function capabilityEnabled(array $input, string $name): bool
    {
        $capabilities = $input['generation_configuration']['capabilities'] ?? [];
        if (! is_array($capabilities)) {
            return false;
        }
        foreach ($capabilities as $capability) {
            if (is_array($capability) && ($capability['name'] ?? null) === $name) {
                return ($capability['state'] ?? null) === 'enabled';
            }
        }

        return false;
    }

    /** @return array<string, string> */
    /** @param list<string> $scopes
     * @return array<string, string>
     */
    private function financialSourceFiles(array $scopes): array
    {
        $root = dirname(__DIR__, 3).'/packages/capability-presets/monetary-operations/versions/1.0.0/src/backend';
        $common = [
            'app/Domain/Money/ExactMoney.php',
            'tests/Unit/ExactMoneyTest.php',
        ];
        $pos = [
            'app/Domain/Money/IdempotencyConflict.php',
            'app/Domain/Money/RecordPosOperation.php',
            'app/Http/Controllers/Api/V1/PosOperationController.php',
            'app/Http/Controllers/Web/PosController.php',
            'app/Models/PosOperation.php',
            'database/migrations/2026_01_01_000003_create_monetary_examples_table.php',
            'database/migrations/2026_01_01_000004_create_pos_operations_table.php',
            'tests/Feature/PosOperationIdempotencyTest.php',
            'tests/Feature/PosOperationApiTest.php',
            'tests/Integration/PosOperationConcurrencyTest.php',
        ];
        $ledger = [
            'app/Domain/Money/JournalReconciliationReport.php',
            'app/Domain/Money/JournalWorkflow.php',
            'app/Http/Controllers/Api/V1/LedgerController.php',
            'app/Http/Controllers/Web/LedgerController.php',
            'app/Models/FinancialJournal.php',
            'app/Models/FinancialJournalLine.php',
            'database/migrations/2026_01_01_000005_create_financial_journals_table.php',
            'tests/Feature/JournalReconciliationReportTest.php',
            'tests/Feature/JournalWorkflowTest.php',
            'tests/Feature/LedgerApiTest.php',
        ];
        $allowed = $common;
        if (in_array('monetary_operations', $scopes, true)) {
            $allowed = [...$allowed, ...$pos];
        }
        if (in_array('accounting_ledger', $scopes, true)) {
            $allowed = [...$allowed, ...$ledger];
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! in_array($path, $allowed, true)) {
                continue;
            }
            $bytes = file_get_contents($file->getPathname());
            if ($bytes === false) {
                throw new PresetValidationException(["Unreadable monetary extension source {$path}."]);
            }
            $files[$path] = $bytes;
        }
        ksort($files, SORT_STRING);

        if (count($files) !== count(array_unique($allowed))) {
            throw new PresetValidationException(['The selected financial capability source set is incomplete.']);
        }

        return $files;
    }

    /** @param array<string, string> $files */
    private function declareMonetaryDependency(array &$files): void
    {
        $composer = json_decode($files['backend/composer.json'], true, 512, JSON_THROW_ON_ERROR);
        $lock = json_decode($files['backend/composer.lock'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($composer) || ! is_array($composer['require'] ?? null) || ! is_array($lock)) {
            throw new PresetValidationException(['The monetary dependency manifests are malformed.']);
        }
        $requirements = [];
        foreach ($composer['require'] as $package => $constraint) {
            $requirements[$package] = $constraint;
            if ($package === 'ext-pcntl') {
                $requirements['brick/math'] = '^1.0';
            }
        }
        $composer['require'] = $requirements;
        $lock['content-hash'] = 'ac7d9bf0ca95c8a414a5e1bf704f3c8b';
        $files['backend/composer.json'] = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $files['backend/composer.lock'] = json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** @param array<string, string> $files
     * @param  array<string, mixed>  $openApi
     */
    private function applyPosSurface(array &$files, array &$openApi): void
    {
        $webRoot = dirname(__DIR__, 3).'/packages/capability-presets/monetary-operations/versions/1.0.0/src/web';
        $page = file_get_contents($webRoot.'/pages/Pos/Index.vue');
        if ($page === false) {
            throw new PresetValidationException(['The POS work surface source is unreadable.']);
        }
        $files['web/src/pages/Pos/Index.vue'] = $page;
        $this->replaceOnce($files['backend/routes/api.php'],
            "use App\\Http\\Controllers\\Api\\V1\\AssetController;\n",
            "use App\\Http\\Controllers\\Api\\V1\\AssetController;\nuse App\\Http\\Controllers\\Api\\V1\\PosOperationController;\n");
        $this->replaceOnce($files['backend/routes/api.php'],
            "    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'update']);\n",
            "    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'update']);\n    Route::post('/pos/operations', [PosOperationController::class, 'store'])->middleware('throttle:api');\n");
        $this->replaceOnce($files['backend/routes/web.php'],
            "use App\\Http\\Controllers\\Web\\MfaController;\n",
            "use App\\Http\\Controllers\\Web\\MfaController;\nuse App\\Http\\Controllers\\Web\\PosController;\n");
        $this->replaceOnce($files['backend/routes/web.php'],
            "        Route::redirect('/', '/assets');\n",
            "        Route::redirect('/', '/assets');\n        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');\n");
        $this->replaceOnce($files['backend/database/seeders/DatabaseSeeder.php'],
            "'assets.update', 'operations.view'])",
            "'assets.update', 'operations.view', 'pos.operate'])");
        $this->replaceOnce($files['web/src/layouts/AppLayout.vue'],
            "            <Link href=\"/assets\" class=\"brand\">{{ t('app.name') }}</Link>\n",
            "            <div class=\"brand-nav\"><Link href=\"/assets\" class=\"brand\">{{ t('app.name') }}</Link><Link href=\"/pos\">{{ t('pos.nav') }}</Link></div>\n");
        $this->replaceOnce($files['web/src/i18n/messages.ts'],
            "        common: { loading: 'Loading…', previous: 'Previous', next: 'Next' },",
            "        pos: { nav: 'Point of sale', title: 'POS operations', intro: 'Record an exact sale, payment, or refund. Amounts are submitted as decimal strings.', type: 'Operation type', sale: 'Sale', payment: 'Payment', refund: 'Refund', related: 'Related sale ID', amount: 'Amount', currency: 'Currency', submit: 'Record operation', processing: 'Recording…', recorded: 'Operation recorded', failed: 'The operation could not be recorded.' },\n        common: { loading: 'Loading…', previous: 'Previous', next: 'Next' },");
        $this->replaceOnce($files['web/src/i18n/messages.ts'],
            "        common: { loading: 'កំពុងផ្ទុក…', previous: 'មុន', next: 'បន្ទាប់' },",
            "        pos: { nav: 'ការលក់', title: 'ប្រតិបត្តិការ POS', intro: 'កត់ត្រាការលក់ ការទូទាត់ ឬការសងប្រាក់ដោយតម្លៃទសភាគត្រឹមត្រូវ។', type: 'ប្រភេទប្រតិបត្តិការ', sale: 'ការលក់', payment: 'ការទូទាត់', refund: 'ការសងប្រាក់', related: 'លេខសម្គាល់ការលក់ដែលពាក់ព័ន្ធ', amount: 'ចំនួនទឹកប្រាក់', currency: 'រូបិយប័ណ្ណ', submit: 'កត់ត្រាប្រតិបត្តិការ', processing: 'កំពុងកត់ត្រា…', recorded: 'បានកត់ត្រាប្រតិបត្តិការ', failed: 'មិនអាចកត់ត្រាប្រតិបត្តិការបានទេ។' },\n        common: { loading: 'កំពុងផ្ទុក…', previous: 'មុន', next: 'បន្ទាប់' },");
        $this->replaceOnce($files['web/src/styles.css'],
            ".form-card input,\n.form-card textarea,",
            ".form-card input,\n.form-card select,\n.form-card textarea,");
        $files['web/src/styles.css'] .= "\n.brand-nav { display: flex; align-items: center; gap: 1rem; }\n.result-card { margin-top: 1rem; overflow-wrap: anywhere; }\n";
        $openApi['paths']['/api/v1/pos/operations'] = [
            'post' => [
                'operationId' => 'recordPosOperation',
                'parameters' => [[
                    'name' => 'Idempotency-Key', 'in' => 'header', 'required' => true,
                    'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 128],
                ]],
                'responses' => [
                    '201' => ['description' => 'Recorded or replayed exact-decimal POS operation'],
                    '403' => ['description' => 'Missing POS permission'],
                    '409' => ['description' => 'Idempotency key payload conflict'],
                    '422' => ['description' => 'Validation failure'],
                ],
            ],
        ];
    }

    /** @param array<string, string> $files
     * @param  array<string, mixed>  $openApi
     */
    private function applyLedgerSurface(array &$files, array &$openApi): void
    {
        $webRoot = dirname(__DIR__, 3).'/packages/capability-presets/monetary-operations/versions/1.0.0/src/web';
        $page = file_get_contents($webRoot.'/pages/Ledger/Index.vue');
        if ($page === false) {
            throw new PresetValidationException(['The ledger work surface source is unreadable.']);
        }
        $files['web/src/pages/Ledger/Index.vue'] = $page;
        $this->replaceOnce($files['backend/routes/api.php'],
            "use App\\Http\\Controllers\\Api\\V1\\AssetController;\n",
            "use App\\Http\\Controllers\\Api\\V1\\AssetController;\nuse App\\Http\\Controllers\\Api\\V1\\LedgerController;\n");
        $this->replaceOnce($files['backend/routes/api.php'],
            "    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'update']);\n",
            "    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'update']);\n"
            ."    Route::get('/ledger/journals', [LedgerController::class, 'index']);\n"
            ."    Route::post('/ledger/journals', [LedgerController::class, 'draft'])->middleware('throttle:api');\n"
            ."    Route::post('/ledger/journals/{journal}/approve', [LedgerController::class, 'approve'])->middleware('throttle:api');\n"
            ."    Route::post('/ledger/journals/{journal}/reverse', [LedgerController::class, 'reverse'])->middleware('throttle:api');\n"
            ."    Route::post('/ledger/close', [LedgerController::class, 'close'])->middleware('throttle:api');\n"
            ."    Route::get('/ledger/reconciliation', [LedgerController::class, 'reconcile']);\n");
        $this->replaceOnce($files['backend/routes/web.php'],
            "use App\\Http\\Controllers\\Web\\AuthController;\n",
            "use App\\Http\\Controllers\\Web\\AuthController;\nuse App\\Http\\Controllers\\Web\\LedgerController;\n");
        $this->replaceOnce($files['backend/routes/web.php'],
            "        Route::redirect('/', '/assets');\n",
            "        Route::redirect('/', '/assets');\n        Route::get('/ledger', [LedgerController::class, 'index'])->name('ledger.index');\n");
        $permissionTail = str_contains($files['backend/database/seeders/DatabaseSeeder.php'], "'pos.operate'])")
            ? "'assets.update', 'operations.view', 'pos.operate'])"
            : "'assets.update', 'operations.view'])";
        $this->replaceOnce($files['backend/database/seeders/DatabaseSeeder.php'],
            $permissionTail,
            str_replace('])', ", 'ledger.view', 'ledger.create', 'ledger.approve', 'ledger.reverse', 'ledger.close'])", $permissionTail));
        if (str_contains($files['web/src/layouts/AppLayout.vue'], '<div class="brand-nav">')) {
            $this->replaceOnce($files['web/src/layouts/AppLayout.vue'],
                '</Link></div>',
                "</Link><Link href=\"/ledger\">{{ t('ledger.nav') }}</Link></div>");
        } else {
            $this->replaceOnce($files['web/src/layouts/AppLayout.vue'],
                "            <Link href=\"/assets\" class=\"brand\">{{ t('app.name') }}</Link>\n",
                "            <div class=\"brand-nav\"><Link href=\"/assets\" class=\"brand\">{{ t('app.name') }}</Link><Link href=\"/ledger\">{{ t('ledger.nav') }}</Link></div>\n");
        }
        $this->replaceOnce($files['web/src/i18n/messages.ts'],
            "        common: { loading: 'Loading…', previous: 'Previous', next: 'Next' },",
            "        ledger: { nav: 'Ledger', title: 'Accounting ledger', intro: 'Create balanced drafts, approve with a different checker, reverse posted journals, close periods, and reconcile exact balances.', create: 'New balanced draft', date: 'Business date', currency: 'Currency', debitAccount: 'Debit account', creditAccount: 'Credit account', amount: 'Amount', saveDraft: 'Save draft', processing: 'Working…', controls: 'Period and reconciliation', checker: 'Authorized checker', reconcile: 'Reconcile', close: 'Close through date', net: 'Net', reconciled: 'Balanced and reconciled', notReconciled: 'Not reconciled', journals: 'Journals', status: 'Status', statusDraft: 'Draft', statusPosted: 'Posted', lines: 'Debit / credit lines', actions: 'Actions', approve: 'Approve and post', reverse: 'Reverse', empty: 'No journals yet.', failed: 'The ledger action could not be completed.' },\n        common: { loading: 'Loading…', previous: 'Previous', next: 'Next' },");
        $this->replaceOnce($files['web/src/i18n/messages.ts'],
            "        common: { loading: 'កំពុងផ្ទុក…', previous: 'មុន', next: 'បន្ទាប់' },",
            "        ledger: { nav: 'បញ្ជីគណនេយ្យ', title: 'បញ្ជីគណនេយ្យ', intro: 'បង្កើតទិនានុប្បវត្តិមានតុល្យភាព អនុម័តដោយអ្នកត្រួតពិនិត្យផ្សេង បញ្ច្រាស ប្រកាសបិទបញ្ជី និងផ្ទៀងផ្ទាត់សមតុល្យត្រឹមត្រូវ។', create: 'ទិនានុប្បវត្តិថ្មីមានតុល្យភាព', date: 'កាលបរិច្ឆេទអាជីវកម្ម', currency: 'រូបិយប័ណ្ណ', debitAccount: 'គណនីឥណពន្ធ', creditAccount: 'គណនីឥណទាន', amount: 'ចំនួនទឹកប្រាក់', saveDraft: 'រក្សាទុកសេចក្តីព្រាង', processing: 'កំពុងដំណើរការ…', controls: 'ការបិទបញ្ជី និងការផ្ទៀងផ្ទាត់', checker: 'អ្នកត្រួតពិនិត្យមានសិទ្ធិ', reconcile: 'ផ្ទៀងផ្ទាត់', close: 'បិទបញ្ជីដល់កាលបរិច្ឆេទ', net: 'សមតុល្យសុទ្ធ', reconciled: 'មានតុល្យភាព និងបានផ្ទៀងផ្ទាត់', notReconciled: 'មិនទាន់ផ្ទៀងផ្ទាត់', journals: 'ទិនានុប្បវត្តិ', status: 'ស្ថានភាព', statusDraft: 'សេចក្តីព្រាង', statusPosted: 'បានប្រកាស', lines: 'បន្ទាត់ឥណពន្ធ / ឥណទាន', actions: 'សកម្មភាព', approve: 'អនុម័ត និងប្រកាស', reverse: 'បញ្ច្រាស', empty: 'មិនទាន់មានទិនានុប្បវត្តិ។', failed: 'មិនអាចបញ្ចប់សកម្មភាពគណនេយ្យបានទេ។' },\n        common: { loading: 'កំពុងផ្ទុក…', previous: 'មុន', next: 'បន្ទាប់' },");
        if (! str_contains($files['web/src/styles.css'], '.form-card select,')) {
            $this->replaceOnce($files['web/src/styles.css'], ".form-card input,\n.form-card textarea,", ".form-card input,\n.form-card select,\n.form-card textarea,");
        }
        $files['web/src/styles.css'] .= "\n.ledger-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 1rem; align-items: start; }\n.ledger-list { margin-top: 1rem; }\n.ledger-line { display: block; white-space: nowrap; }\n.row-actions { display: flex; flex-wrap: wrap; gap: .5rem; }\n";
        $openApi['paths']['/api/v1/ledger/journals'] = [
            'get' => ['operationId' => 'listJournals', 'responses' => ['200' => ['description' => 'Authorized journal list'], '403' => ['description' => 'Forbidden']]],
            'post' => ['operationId' => 'createJournalDraft', 'responses' => ['201' => ['description' => 'Balanced draft created'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Validation or balance failure']]],
        ];
        $openApi['paths']['/api/v1/ledger/journals/{journal}/approve'] = ['post' => ['operationId' => 'approveJournal', 'responses' => ['200' => ['description' => 'Approved and posted'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Maker-checker or period failure']]]];
        $openApi['paths']['/api/v1/ledger/journals/{journal}/reverse'] = ['post' => ['operationId' => 'reverseJournal', 'responses' => ['201' => ['description' => 'Linked reversal posted'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Reversal policy failure']]]];
        $openApi['paths']['/api/v1/ledger/close'] = ['post' => ['operationId' => 'closeLedgerPeriod', 'responses' => ['200' => ['description' => 'Close recorded'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Validation failure']]]];
        $openApi['paths']['/api/v1/ledger/reconciliation'] = ['get' => ['operationId' => 'reconcileLedger', 'responses' => ['200' => ['description' => 'Exact account reconciliation'], '403' => ['description' => 'Forbidden'], '422' => ['description' => 'Validation failure']]]];
    }

    private function replaceOnce(string &$subject, string $search, string $replacement): void
    {
        if (substr_count($subject, $search) !== 1) {
            throw new PresetValidationException(['A capability surface insertion point is missing or ambiguous.']);
        }
        $subject = str_replace($search, $replacement, $subject);
    }

    /** @return array<string, string> */
    private function templateFiles(string $projectName, string $englishNavigationLabel, string $khmerNavigationLabel): array
    {
        $root = dirname(__DIR__, 3).'/packages/presets/business-web/versions/'.self::VERSION.'/template';
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file->isFile() || str_contains($file->getPathname(), '/node_modules/')) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! preg_match('#^(?:(?:backend|web|deploy|docs|bruno|\.github)/[A-Za-z0-9_./-]+|\.(?:dockerignore|env\.example)|compose\.yaml|LICENSES\.md)$#', $path) || str_contains($path, '..')
                || preg_match('#(^|/)\.env$|(^|/)(vendor|node_modules|\.git)(/|$)|storage/logs/#', $path)) {
                throw new PresetValidationException(["Forbidden v1 preset output path {$path}."]);
            }
            $content = file_get_contents($file->getPathname());
            if ($content === false) {
                throw new PresetValidationException(["Unreadable v1 preset template {$path}."]);
            }
            $rendered = str_replace(
                ['{{PROJECT_NAME}}', '{{ PROJECT_NAME }}'],
                $this->brandNameForPath($projectName, $path),
                $content,
            );
            if ($path === 'web/src/i18n/messages.ts') {
                if (substr_count($rendered, "title: 'Assets'") !== 1
                    || substr_count($rendered, "title: 'ទ្រព្យសម្បត្តិ'") !== 1) {
                    throw new PresetValidationException(['The v1 navigation label insertion points are missing or ambiguous.']);
                }
                $rendered = str_replace(
                    ["title: 'Assets'", "title: 'ទ្រព្យសម្បត្តិ'"],
                    ["title: '".$this->typescriptString($englishNavigationLabel)."'", "title: '".$this->typescriptString($khmerNavigationLabel)."'"],
                    $rendered,
                );
            }
            $files[$path] = $rendered;
        }

        return $files;
    }

    private function brandNameForPath(string $brandName, string $path): string
    {
        if (str_ends_with($path, '.json')) {
            $encoded = json_encode($brandName, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            return substr($encoded, 1, -1);
        }

        if (str_ends_with($path, '.ts')) {
            return $this->typescriptString($brandName);
        }

        return $brandName;
    }

    private function validNavigationLabel(mixed $label): bool
    {
        return is_string($label)
            && $label !== ''
            && trim($label) === $label
            && mb_strlen($label) <= 80
            && ! preg_match('/[\x00-\x1F\x7F]/u', $label);
    }

    private function typescriptString(string $value): string
    {
        return str_replace(
            ['\\', "'", "\u{2028}", "\u{2029}"],
            ['\\\\', "\\'", '\\u2028', '\\u2029'],
            $value,
        );
    }
}
