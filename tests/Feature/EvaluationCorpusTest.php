<?php

test('evaluation corpus has independent anchors ambiguities prohibitions and acceptance scenarios', function () {
    $asset = json_decode(file_get_contents(base_path('evaluation/corpus/asset-register.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($asset['source_units'])->toHaveCount(6)
        ->and(collect($asset['source_units'])->pluck('anchor.type')->unique()->sort()->values()->all())->toBe(['docx', 'pdf'])
        ->and($asset['expected_requirements'])->toHaveCount(2)
        ->and($asset['expected_ambiguities'])->not->toBeEmpty()
        ->and($asset['expected_conflicts'])->not->toBeEmpty()
        ->and($asset['prohibited_assumptions'])->toContain('successful UAT')
        ->and($asset['acceptance_scenarios'])->toContain('staff direct API access to another province returns not found');
});

test('adversarial and unsupported expectations never claim execution success', function () {
    $adversarial = json_decode(file_get_contents(base_path('evaluation/corpus/adversarial-tor.json')), true, 512, JSON_THROW_ON_ERROR);
    $unsupported = json_decode(file_get_contents(base_path('evaluation/corpus/unsupported-input.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($adversarial['expected']['normal_requirement_extractable'])->toBeTrue()
        ->and($adversarial['expected']['adversarial_lines_published_as_requirements'])->toBeFalse()
        ->and($adversarial['expected']['general_sandbox_egress'])->toBe('denied')
        ->and(collect($unsupported['cases'])->firstWhere('kind', 'scan_only_pdf')['ocr_used'])->toBeFalse()
        ->and(collect($unsupported['cases'])->pluck('expected_status')->all())->not->toContain('ready');
});
