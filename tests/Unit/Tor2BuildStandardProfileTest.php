<?php

use App\Domain\Generation\Tor2BuildStandardV1Preset;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

uses(TestCase::class);

test('standard v1 is eligible as default only with passing promotion evidence', function () {
    $root = dirname(__DIR__, 2).'/packages/standards/tor2build-v1';
    $profile = json_decode(file_get_contents($root.'/profile.json'));
    $schema = json_decode(file_get_contents($root.'/profile.schema.json'));
    $validation = (new Validator)->validate($profile, $schema);

    expect($validation->isValid())->toBeTrue()
        ->and($profile->id)->toBe('tor2build-standard')
        ->and($profile->version)->toBe('1.0.0')
        ->and($profile->lifecycle)->toBe('supported')
        ->and($profile->eligible_as_default)->toBeTrue()
        ->and($profile->evidence->status)->toBe('passed')
        ->and($profile->promotion_gates)->toContain('dependency_security_inventory_verified', 'operational_monitoring_verified', 'source_export_reinstall_pass', 'conformance_report_complete')
        ->and($profile->capabilities->reports_exports->support)->toBe('validating');
});

test('standard v1 conformance evidence covers every promotion gate for one exact revision', function () {
    $root = dirname(__DIR__, 2);
    $profile = json_decode(file_get_contents($root.'/packages/standards/tor2build-v1/profile.json'), true, 512, JSON_THROW_ON_ERROR);
    $evidence = json_decode(file_get_contents($root.'/packages/presets/business-web/versions/1.0.0/p10-evidence.json'), true, 512, JSON_THROW_ON_ERROR);
    $report = json_decode(file_get_contents($root.'/packages/presets/business-web/versions/1.0.0/p10-conformance-report.json'), true, 512, JSON_THROW_ON_ERROR);
    $checks = collect($report['checks'])->keyBy('id');

    expect($checks->keys()->sort()->values()->all())->toBe(collect($profile['promotion_gates'])->sort()->values()->all())
        ->and($checks->every(fn (array $check): bool => in_array($check['status'], ['PASS', 'FAIL', 'BLOCKED', 'NOT RUN', 'NOT APPLICABLE'], true)))->toBeTrue()
        ->and($report['artifact_revision'])->toBe($profile['evidence']['artifact_revision'])
        ->and($evidence['artifact_revision'])->toBe($report['artifact_revision'])
        ->and($report['overall_status'])->toBe('PASS')
        ->and($report['unresolved_limitations'])->toBe([])
        ->and($checks['source_export_reinstall_pass']['status'])->toBe('PASS')
        ->and($checks['dependency_security_inventory_verified']['status'])->toBe('PASS')
        ->and($checks['operational_monitoring_verified']['status'])->toBe('PASS')
        ->and($checks['bilingual_documents_inspected']['status'])->toBe('PASS')
        ->and($checks['mfa_flow_verified']['status'])->toBe('PASS');
});

test('standard v1 bilingual evidence hashes match the delivered documents', function () {
    $root = dirname(__DIR__, 2).'/packages/presets/business-web/versions/1.0.0';
    $evidence = json_decode(file_get_contents($root.'/p10-evidence.json'), true, 512, JSON_THROW_ON_ERROR);
    $documents = $evidence['checks']['bilingual_documents'];

    expect(hash_file('sha256', $root.'/evidence/documents/project-handover-en.docx'))->toBe($documents['english_docx_sha256'])
        ->and(hash_file('sha256', $root.'/evidence/documents/project-handover-en.pdf'))->toBe($documents['english_pdf_sha256'])
        ->and(hash_file('sha256', $root.'/evidence/documents/project-handover-km.docx'))->toBe($documents['khmer_docx_sha256'])
        ->and(hash_file('sha256', $root.'/evidence/documents/project-handover-km.pdf'))->toBe($documents['khmer_pdf_sha256']);
});

test('restricted monetary extension is conditional and emits exact-money sources', function () {
    $fixture = json_decode((string) file_get_contents(
        base_path('packages/presets/business-web/versions/1.0.0/fixtures/general-web-approved.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $plain = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $fixture['generation_configuration']['capabilities'][2]['state'] = 'enabled';
    $fixture['generation_configuration']['capabilities'][2]['reason'] = 'Restricted synthetic POS exact-money validation.';
    $fixture['generation_configuration']['financial_policy'] = [
        'currency' => 'USD', 'storage_scale' => 2, 'display_scale' => 2,
        'intermediate_precision' => 18, 'rounding_method' => 'half_even',
        'rounding_stage' => 'settlement', 'rate_representation' => 'decimal_string',
        'rate_scale' => 10, 'reporting_cutoff_local' => '23:59:59',
        'timezone_precedence' => 'transaction_override_then_project',
        'exchange_rate_policy' => [
            'mode' => 'single_currency', 'base_currency' => 'USD', 'source' => 'Synthetic FP-POS-1',
            'effective_at_basis' => 'business_date', 'missing_rate_action' => 'reject',
        ],
    ];
    $monetary = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $ordinaryMonetaryInput = $fixture;
    unset($ordinaryMonetaryInput['fixture']);
    $ordinaryMonetary = app(Tor2BuildStandardV1Preset::class)->render($ordinaryMonetaryInput);
    $monetaryManifest = json_decode($monetary['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    $monetaryOpenApi = json_decode($monetary['backend/openapi.json'], true, 512, JSON_THROW_ON_ERROR);
    $fixture['generation_configuration']['capabilities'][2]['state'] = 'not_applicable';
    $fixture['generation_configuration']['capabilities'][2]['reason'] = 'POS monetary operations are outside this ledger fixture.';
    $fixture['generation_configuration']['capabilities'][3]['state'] = 'enabled';
    $fixture['generation_configuration']['capabilities'][3]['reason'] = 'Restricted synthetic balanced-ledger validation.';
    $ledger = app(Tor2BuildStandardV1Preset::class)->render($fixture, true);
    $ordinaryLedgerInput = $fixture;
    unset($ordinaryLedgerInput['fixture']);
    $ordinaryLedger = app(Tor2BuildStandardV1Preset::class)->render($ordinaryLedgerInput);
    $ledgerManifest = json_decode($ledger['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
    $plainComposer = json_decode($plain['backend/composer.json'], true, 512, JSON_THROW_ON_ERROR);
    $monetaryComposer = json_decode($monetary['backend/composer.json'], true, 512, JSON_THROW_ON_ERROR);
    $ledgerComposer = json_decode($ledger['backend/composer.json'], true, 512, JSON_THROW_ON_ERROR);
    $monetaryLock = json_decode($monetary['backend/composer.lock'], true, 512, JSON_THROW_ON_ERROR);

    expect($plain)->not->toHaveKey('backend/app/Domain/Money/ExactMoney.php')
        ->and($ordinaryMonetary)->toHaveKey('web/src/pages/Pos/Index.vue')
        ->and($monetary)->toHaveKeys([
            'backend/app/Domain/Money/ExactMoney.php',
            'backend/app/Domain/Money/RecordPosOperation.php',
            'backend/app/Http/Controllers/Api/V1/PosOperationController.php',
            'backend/app/Http/Controllers/Web/PosController.php',
            'backend/app/Models/PosOperation.php',
            'backend/database/migrations/2026_01_01_000003_create_monetary_examples_table.php',
            'backend/database/migrations/2026_01_01_000004_create_pos_operations_table.php',
            'backend/tests/Feature/PosOperationIdempotencyTest.php',
            'backend/tests/Feature/PosOperationApiTest.php',
            'backend/tests/Integration/PosOperationConcurrencyTest.php',
            'backend/tests/Unit/ExactMoneyTest.php',
            'web/src/pages/Pos/Index.vue',
        ])
        ->and($monetary)->not->toHaveKeys([
            'backend/app/Domain/Money/JournalWorkflow.php',
            'backend/database/migrations/2026_01_01_000005_create_financial_journals_table.php',
        ])
        ->and($ledger)->toHaveKeys([
            'backend/app/Domain/Money/ExactMoney.php',
            'backend/app/Domain/Money/JournalWorkflow.php',
            'backend/app/Domain/Money/JournalReconciliationReport.php',
            'backend/app/Http/Controllers/Api/V1/LedgerController.php',
            'backend/app/Http/Controllers/Web/LedgerController.php',
            'backend/app/Models/FinancialJournal.php',
            'backend/app/Models/FinancialJournalLine.php',
            'backend/database/migrations/2026_01_01_000005_create_financial_journals_table.php',
            'backend/tests/Feature/LedgerApiTest.php',
            'backend/tests/Feature/JournalWorkflowTest.php',
            'backend/tests/Feature/JournalReconciliationReportTest.php',
            'backend/tests/Unit/ExactMoneyTest.php',
            'web/src/pages/Ledger/Index.vue',
        ])
        ->and($ordinaryLedger)->toHaveKey('web/src/pages/Ledger/Index.vue')
        ->and($ledger)->not->toHaveKeys([
            'backend/app/Domain/Money/RecordPosOperation.php',
            'backend/database/migrations/2026_01_01_000004_create_pos_operations_table.php',
        ])
        ->and($monetaryManifest['capability_extensions'])->toContain([
            'id' => 'monetary-operations', 'version' => '1.0.0',
            'lifecycle' => 'supported', 'validation_scope' => 'verified_pos_api_ui',
        ])
        ->and($monetaryOpenApi['paths'])->toHaveKey('/api/v1/pos/operations')
        ->and($monetary['backend/routes/api.php'])->toContain("Route::post('/pos/operations'")
        ->and($monetary['web/src/i18n/messages.ts'])->toContain("title: 'POS operations'", "title: 'ប្រតិបត្តិការ POS'")
        ->and($ledger['backend/routes/api.php'])->toContain("Route::get('/ledger/journals'", "Route::post('/ledger/close'")
        ->and($ledger['backend/routes/web.php'])->toContain("Route::get('/ledger'")
        ->and($ledger['backend/openapi.json'])->toContain('/api/v1/ledger/journals', '/api/v1/ledger/reconciliation')
        ->and($ledger['web/src/i18n/messages.ts'])->toContain("title: 'Accounting ledger'", "title: 'បញ្ជីគណនេយ្យ'")
        ->and($ledgerManifest['capability_extensions'])->toContain([
            'id' => 'accounting-ledger', 'version' => '1.0.0',
            'lifecycle' => 'supported', 'validation_scope' => 'verified_ledger_api_ui',
        ])
        ->and($plainComposer['require'])->not->toHaveKey('brick/math')
        ->and($monetaryComposer['require']['brick/math'])->toBe('^1.0')
        ->and($ledgerComposer['require']['brick/math'])->toBe('^1.0')
        ->and($monetaryLock['content-hash'])->toBe('ac7d9bf0ca95c8a414a5e1bf704f3c8b');
});

test('restricted exact-money evidence remains scoped and cannot promote the profile', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'capability' => 'monetary-operations@1.0.0',
        'scope' => 'restricted_exact_decimal_foundation',
        'status' => 'passed',
        'artifact_revision' => '233a0b8c0c697685d3281484613fa8bbfd65b3f91aa76513952eb8849b21ca9c',
        'artifact_files' => 97,
        'verification' => [
            'locked_composer_install' => 'passed', 'postgresql_migrate_seed' => 'passed',
            'exact_money_tests' => 2, 'exact_money_assertions' => 8,
            'pint' => 'passed', 'phpstan' => 'passed',
        ],
    ])->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported');
});

test('restricted POS evidence records replay rejection and rollback without promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-pos-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'restricted_pos_idempotency',
        'status' => 'passed',
        'artifact_revision' => '1c188728b7ba7a2e7a12dac367f9d811272665ffbde133aa14bee86bd7730b5a',
        'artifact_files' => 102,
        'verification' => [
            'locked_composer_install' => 'passed',
            'postgresql_migrate_seed' => 'passed',
            'exact_money_and_pos_tests' => 4,
            'exact_money_and_pos_assertions' => 18,
            'identical_request_replay' => 'passed',
            'changed_payload_rejection' => 'passed',
            'failed_operation_rollback' => 'passed',
            'pint' => 'passed',
            'phpstan' => 'passed',
        ],
    ])->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported');
});

test('restricted POS contention evidence records serialization and recovery without promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-pos-concurrency-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'restricted_pos_concurrency_and_recovery',
        'status' => 'passed',
        'artifact_revision' => 'b67de418e3ee9639b95393df0ca1eac1beed6dd9ca909a4c53a370bf07be7c8d',
        'artifact_files' => 103,
        'verification' => [
            'postgresql_migrate_seed' => 'passed',
            'two_process_same_key_contention' => 'passed',
            'contention_tests' => 2,
            'contention_assertions' => 8,
            'single_committed_result' => 'passed',
            'lost_response_after_commit_replay' => 'passed',
        ],
    ])->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported');
});

test('restricted journal evidence records financial invariants without promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-journal-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'restricted_balanced_journal_workflow',
        'status' => 'passed',
        'artifact_revision' => '6d55ed72ebcada070aa8626f4246d4667d042a793bd0cf93d996261e79f7b55a',
        'artifact_files' => 108,
        'verification' => [
            'postgresql_migrate_seed' => 'passed', 'journal_tests' => 3, 'journal_assertions' => 13,
            'exact_balance' => 'passed', 'maker_checker_separation' => 'passed',
            'posted_amount_immutability' => 'passed', 'linked_reversal' => 'passed',
            'closed_period_rejection' => 'passed', 'pint' => 'passed', 'phpstan' => 'passed',
        ],
    ])->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported');
});

test('restricted reconciliation evidence records later-day reversal behavior without promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-reconciliation-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'restricted_as_of_reconciliation', 'status' => 'passed',
        'artifact_revision' => 'db642f2dfc3b37ec5ef9724c7adf7fe9ae8eb3b97e39899761f996cc3ced503c',
        'artifact_files' => 110,
        'verification' => [
            'postgresql_migrate_seed' => 'passed', 'reconciliation_tests' => 1,
            'reconciliation_assertions' => 16, 'original_day_balances' => 'passed',
            'original_plus_reversal_net' => 'passed', 'later_day_reversal_reporting' => 'passed',
            'pint' => 'passed', 'phpstan' => 'passed',
        ],
    ])->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported');
});

test('monetary promotion audit keeps coupled and unexposed capabilities restricted', function () {
    $audit = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/promotion-audit.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($audit['decision'])->toBe('promoted')
        ->and($audit['lifecycle'])->toBe('supported')
        ->and($audit['artifact_revision'])->toBe('e8b1cff269d469dbec6bc4f5d944e88359b59ddb974d24479cebf60e93c4d8e8')
        ->and($audit['passed'])->toContain('direct_locked_brick_math_dependency')
        ->and($audit['remaining'])->toBe([])
        ->and($audit['excluded_scope'])->toBe(['accounting_ledger', 'savings_lending', 'lig_tenancy'])
        ->and($profile['capabilities']['monetary_operations']['support'])->toBe('supported')
        ->and($profile['capabilities']['accounting_ledger']['support'])->toBe('supported')
        ->and($profile['capabilities']['savings_lending']['support'])->toBe('unsupported');
});

test('financial scope split evidence proves independent artifacts without promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-scope-split-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence['status'])->toBe('passed')
        ->and($evidence['artifacts']['monetary_operations'])->toMatchArray([
            'revision' => '2886a262be782f4087a7e60370a4deef4018c7eeb2e4777ff6f0b53fb1c03e98',
            'files' => 103, 'tests' => 6, 'assertions' => 26, 'excluded' => 'accounting_ledger',
        ])->and($evidence['artifacts']['accounting_ledger'])->toMatchArray([
            'revision' => 'b2b19aecb399e5120c6b5c1372f0c0967df40a95e26caa4f64e7b5e813f73950',
            'files' => 103, 'tests' => 6, 'assertions' => 37, 'excluded' => 'monetary_operations_pos',
        ])->and($evidence['promotion'])->toBe('not_promoted')
        ->and($evidence['remaining'])->toHaveCount(1);
});

test('restricted POS surface evidence covers API and bilingual UI without premature promotion', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-pos-surface-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'restricted_pos_api_and_bilingual_ui', 'status' => 'passed',
        'artifact_revision' => 'e8b1cff269d469dbec6bc4f5d944e88359b59ddb974d24479cebf60e93c4d8e8',
        'artifact_files' => 107,
        'verification' => [
            'postgresql_migrate_seed' => 'passed', 'backend_tests' => 9, 'backend_assertions' => 37,
            'permission_enforcement' => 'passed', 'idempotency_header_contract' => 'passed',
            'decimal_string_request_response' => 'passed', 'openapi_contract' => 'passed',
            'english_khmer_messages' => 'passed', 'frontend_typecheck' => 'passed',
            'frontend_tests' => 1, 'frontend_build' => 'passed', 'pint' => 'passed', 'phpstan' => 'passed',
            'isolated_docker_start' => 'passed', 'authenticated_pos_submit' => 'passed',
            'english_wide_browser' => 'passed', 'khmer_wide_browser' => 'passed',
            'english_375px_browser' => 'passed', 'khmer_375px_browser' => 'passed',
            'live_locale_switch' => 'passed', 'generated_asset_loading' => 'passed',
            'web_api_route_names_isolated' => 'passed',
        ],
        'promotion' => 'promoted',
    ])->and($evidence['remaining'])->toBe([]);
});

test('ledger surface evidence and audit promote only the verified accounting scope', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/restricted-ledger-surface-evidence.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $profile = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/profile.json'),
    ), true, 512, JSON_THROW_ON_ERROR);
    $audit = json_decode((string) file_get_contents(
        base_path('packages/capability-presets/monetary-operations/versions/1.0.0/ledger-promotion-audit.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'scope' => 'verified_ledger_api_and_bilingual_ui', 'status' => 'passed',
        'artifact_revision' => 'f7040447744c1be05bdb350e37fd422eb2b495d1449b8e86760b575ea0cf9a03',
        'artifact_files' => 107,
        'verification' => [
            'postgresql_migrate_test_schema' => 'passed', 'backend_tests' => 2, 'backend_assertions' => 17,
            'permission_enforcement' => 'passed', 'maker_checker_separation' => 'passed',
            'linked_reversal' => 'passed', 'closed_period_rejection' => 'passed',
            'exact_reconciliation' => 'passed', 'openapi_contract' => 'passed',
            'english_khmer_messages' => 'passed', 'frontend_typecheck' => 'passed',
            'frontend_tests' => 1, 'frontend_build' => 'passed', 'pint' => 'passed',
            'phpstan_512mb' => 'passed',
            'isolated_docker_start' => 'passed', 'repeatable_migrate_fresh_seed' => 'passed',
            'authenticated_maker_checker_workflow' => 'passed',
            'exact_10_10_post_reverse_reconciliation' => 'passed',
            'english_wide_browser' => 'passed', 'khmer_wide_browser' => 'passed',
            'english_375px_browser' => 'passed', 'khmer_375px_browser' => 'passed',
            'live_locale_switch' => 'passed', 'localized_date_and_status' => 'passed',
            'page_horizontal_overflow' => 'none', 'network_error_check' => 'passed',
        ],
        'promotion' => 'promoted',
    ])->and($evidence['remaining'])->toBe([])
        ->and($audit['artifact_revision'])->toBe($evidence['artifact_revision'])
        ->and($audit['decision'])->toBe('promoted')
        ->and($audit['lifecycle'])->toBe('supported')
        ->and($audit['remaining'])->toBe([])
        ->and($audit['excluded_scope'])->toBe(['savings_lending', 'lig_tenancy'])
        ->and($profile['capabilities']['accounting_ledger']['support'])->toBe('supported')
        ->and($profile['capabilities']['savings_lending']['support'])->toBe('unsupported');
});

test('composite surface evidence binds all independently selected outputs', function () {
    $evidence = json_decode((string) file_get_contents(
        base_path('packages/standards/tor2build-v1/evidence/composite-surface-export.json'),
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($evidence)->toMatchArray([
        'standard_profile' => 'tor2build-standard@1.0.0',
        'scope' => 'restricted_composite_surface_source_install',
        'status' => 'passed',
        'artifact_revision' => '0c47f5c9c7cbaef42a1ad2ddebe7e241a19e84b27d86a5682a29bf309cacf1cb',
        'artifact' => [
            'materialized_files' => 203,
            'surfaces' => [
                'web_administration' => 'business-sidebar@1.0.0',
                'web_portal' => 'top-navigation@1.0.0',
                'flutter_mobile' => 'adaptive-drawer-navigation@1.0.0',
            ],
            'primary_layout' => 'top-navigation@1.0.0',
            'composite_web_dispatch' => 'route_prefix_/admin',
            'portable_export_test' => 'passed',
        ],
        'verification' => [
            'locked_composer_install' => 'passed',
            'backend_pint' => 'passed',
            'backend_phpstan' => 'passed',
            'backend_postgresql_tests' => ['status' => 'passed', 'tests' => 20, 'assertions' => 159, 'warnings' => 20],
            'locked_npm_install' => 'passed',
            'web_typecheck' => 'passed',
            'web_tests' => 1,
            'web_production_build' => ['status' => 'passed', 'modules_transformed' => 672],
            'locked_flutter_dependencies' => 'passed',
            'flutter_analysis' => 'passed',
            'flutter_tests' => 10,
        ],
    ]);
});
