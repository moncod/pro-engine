<?php

namespace App\Domain\ProjectSpec;

use Illuminate\Validation\ValidationException;

final class FinancialPolicy
{
    /** @param array<string, mixed> $policy */
    public function validate(array $policy, string $businessTimezone): void
    {
        $required = [
            'currency', 'storage_scale', 'display_scale', 'intermediate_precision',
            'rounding_method', 'rounding_stage', 'rate_representation', 'rate_scale',
            'reporting_cutoff_local', 'timezone_precedence', 'exchange_rate_policy',
        ];
        if (array_diff($required, array_keys($policy)) !== []) {
            $this->fail('Every exact-money policy field is required.');
        }
        if (! is_string($policy['currency']) || preg_match('/^[A-Z]{3}$/', $policy['currency']) !== 1) {
            $this->fail('Currency must be an uppercase ISO 4217 code.');
        }
        $storageScale = $policy['storage_scale'];
        $displayScale = $policy['display_scale'];
        $precision = $policy['intermediate_precision'];
        $rateScale = $policy['rate_scale'];
        if (! is_int($storageScale) || $storageScale < 0 || $storageScale > 12
            || ! is_int($displayScale) || $displayScale < 0 || $displayScale > $storageScale
            || ! is_int($precision) || $precision < $storageScale + 6 || $precision > 38
            || ! is_int($rateScale) || $rateScale < 6 || $rateScale > 18) {
            $this->fail('Money and rate scale or intermediate precision is invalid.');
        }
        if (! in_array($policy['rounding_method'], ['half_up', 'half_even', 'down', 'up'], true)
            || ! in_array($policy['rounding_stage'], ['line', 'subtotal', 'settlement'], true)
            || $policy['rate_representation'] !== 'decimal_string') {
            $this->fail('Rounding and rate representation must use an approved exact policy.');
        }
        if (! is_string($policy['reporting_cutoff_local'])
            || preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/', $policy['reporting_cutoff_local']) !== 1
            || $policy['timezone_precedence'] !== 'transaction_override_then_project'
            || ! in_array($businessTimezone, timezone_identifiers_list(), true)) {
            $this->fail('Reporting cutoff or timezone precedence is invalid.');
        }
        $exchange = $policy['exchange_rate_policy'];
        if (! is_array($exchange)
            || ! in_array($exchange['mode'] ?? null, ['single_currency', 'approved_rate_table'], true)
            || ! is_string($exchange['base_currency'] ?? null)
            || preg_match('/^[A-Z]{3}$/', $exchange['base_currency']) !== 1
            || ! is_string($exchange['source'] ?? null) || trim($exchange['source']) === ''
            || ! in_array($exchange['effective_at_basis'] ?? null, ['transaction_time', 'business_date'], true)
            || ($exchange['missing_rate_action'] ?? null) !== 'reject') {
            $this->fail('Exchange-rate policy is incomplete or permits an implicit rate.');
        }
        if ($exchange['mode'] === 'single_currency' && $exchange['base_currency'] !== $policy['currency']) {
            $this->fail('A single-currency policy must use the transaction currency as its base.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'generation_configuration.financial_policy' => $message,
        ]);
    }
}
