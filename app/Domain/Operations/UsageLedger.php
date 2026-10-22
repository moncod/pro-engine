<?php

namespace App\Domain\Operations;

use App\Models\Project;
use App\Models\UsageEvent;
use App\Models\UsageLimit;
use App\Models\UsageReservation;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class UsageLedger
{
    private const DIMENSIONS = ['model_tokens', 'extraction_units', 'sandbox_seconds', 'stored_bytes'];

    /** @param array<string, mixed> $requested */
    public function reserve(Project $project, string $sourceType, string $sourceId, string $idempotencyKey, array $requested): UsageReservation
    {
        $amounts = $this->normalize($requested);

        return DB::transaction(function () use ($project, $sourceType, $sourceId, $idempotencyKey, $amounts): UsageReservation {
            Workspace::query()->lockForUpdate()->findOrFail($project->workspace_id);
            $existing = UsageReservation::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ($existing->project_id !== $project->id || $existing->source_id !== $sourceId || $existing->reserved !== $amounts) {
                    throw new RuntimeException('Usage reservation idempotency key was reused with different scope or amounts.');
                }

                return $existing;
            }

            foreach ([null, $project->id] as $projectId) {
                $limit = UsageLimit::query()->where('workspace_id', $project->workspace_id)->where('project_id', $projectId)->first();
                $limits = $limit ? [
                    'model_tokens' => $limit->model_tokens_limit,
                    'extraction_units' => $limit->extraction_units_limit,
                    'sandbox_seconds' => $limit->sandbox_seconds_limit,
                    'stored_bytes' => $limit->stored_bytes_limit,
                ] : ($projectId === null ? $this->defaultLimits() : []);
                foreach ($limits as $dimension => $maximum) {
                    if ($maximum === null || ! in_array($dimension, self::DIMENSIONS, true)) {
                        continue;
                    }
                    if ($amounts[$dimension] === 0) {
                        continue;
                    }
                    $eventColumn = $dimension === 'model_tokens' ? null : $dimension;
                    $events = UsageEvent::query()->where('workspace_id', $project->workspace_id)
                        ->when($projectId, fn ($query) => $query->where('project_id', $projectId));
                    $used = $eventColumn === null
                        ? (int) $events->sum(DB::raw('model_input_tokens + model_output_tokens'))
                        : (int) $events->sum($eventColumn);
                    $active = UsageReservation::query()->where('workspace_id', $project->workspace_id)->where('status', 'active')
                        ->when($projectId, fn ($query) => $query->where('project_id', $projectId))->get()->sum(fn (UsageReservation $reservation): int => (int) ($reservation->reserved[$dimension] ?? 0));
                    if ($used + $active + $amounts[$dimension] > (int) $maximum) {
                        throw new RuntimeException("Usage limit exceeded for {$dimension}; reduce the request or ask a workspace owner to raise the limit.");
                    }
                }
            }

            return UsageReservation::query()->create(['workspace_id' => $project->workspace_id, 'project_id' => $project->id,
                'source_type' => $sourceType, 'source_id' => $sourceId, 'idempotency_key' => $idempotencyKey,
                'reserved' => $amounts, 'status' => 'active', 'measurement_status' => 'pending']);
        });
    }

    /**
     * @param  array<string, mixed>  $actual
     * @param  array<string, mixed>  $providerMetadata
     */
    public function reconcile(UsageReservation|string $reservation, string $deduplicationKey, array $actual, string $measurementStatus, array $providerMetadata = []): UsageEvent
    {
        if (! in_array($measurementStatus, ['measured', 'estimated', 'unknown'], true)) {
            throw new RuntimeException('Unsupported usage measurement status.');
        }

        return DB::transaction(function () use ($reservation, $deduplicationKey, $actual, $measurementStatus, $providerMetadata): UsageEvent {
            $locked = UsageReservation::query()->lockForUpdate()->findOrFail($reservation instanceof UsageReservation ? $reservation->id : $reservation);
            $existing = UsageEvent::query()->where('deduplication_key', $deduplicationKey)->first();
            if ($existing) {
                return $existing;
            }
            $amounts = $measurementStatus === 'unknown' ? $locked->reserved : $this->normalize($actual);
            $event = UsageEvent::query()->create(['workspace_id' => $locked->workspace_id, 'project_id' => $locked->project_id,
                'usage_reservation_id' => $locked->id, 'source_type' => $locked->source_type, 'source_id' => $locked->source_id,
                'deduplication_key' => $deduplicationKey, 'measurement_status' => $measurementStatus,
                'model_input_tokens' => $amounts['model_input_tokens'], 'model_output_tokens' => $amounts['model_output_tokens'],
                'extraction_units' => $amounts['extraction_units'], 'sandbox_seconds' => $amounts['sandbox_seconds'],
                'stored_bytes' => $amounts['stored_bytes'], 'provider_metadata' => $this->safeMetadata($providerMetadata)]);
            $locked->update(['reconciled' => $amounts, 'status' => 'reconciled', 'measurement_status' => $measurementStatus, 'reconciled_at' => now()]);

            return $event;
        });
    }

    /** @return array<string, mixed> */
    public function summary(Project $project): array
    {
        $events = UsageEvent::query()->where('project_id', $project->id);

        return ['measured' => [
            'model_input_tokens' => (int) (clone $events)->sum('model_input_tokens'),
            'model_output_tokens' => (int) (clone $events)->sum('model_output_tokens'),
            'extraction_units' => (int) (clone $events)->sum('extraction_units'),
            'sandbox_seconds' => (int) (clone $events)->sum('sandbox_seconds'),
            'stored_bytes' => (int) (clone $events)->sum('stored_bytes'),
        ], 'pending_reservations' => UsageReservation::query()->where('project_id', $project->id)->where('status', 'active')->get(['id', 'source_type', 'source_id', 'reserved', 'created_at']),
            'unresolved_events' => (clone $events)->where('measurement_status', 'unknown')->count(),
            'monetary_estimate' => null, 'note' => 'No price table is configured; usage is not an invoice.'];
    }

    /**
     * @param  array<string, mixed>  $amounts
     * @return array{model_tokens: int, model_input_tokens: int, model_output_tokens: int, extraction_units: int, sandbox_seconds: int, stored_bytes: int}
     */
    private function normalize(array $amounts): array
    {
        $input = max(0, (int) ($amounts['model_input_tokens'] ?? 0));
        $output = max(0, (int) ($amounts['model_output_tokens'] ?? 0));

        return ['model_tokens' => $input + $output, 'model_input_tokens' => $input, 'model_output_tokens' => $output,
            'extraction_units' => max(0, (int) ($amounts['extraction_units'] ?? 0)),
            'sandbox_seconds' => max(0, (int) ($amounts['sandbox_seconds'] ?? 0)),
            'stored_bytes' => max(0, (int) ($amounts['stored_bytes'] ?? 0))];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function safeMetadata(array $metadata): array
    {
        return collect($metadata)->only(['provider', 'model', 'provider_request_id', 'usage_source', 'price_source_version', 'currency'])->all();
    }

    /** @return array<string, int|null> */
    private function defaultLimits(): array
    {
        $configured = config('operations.default_limits');
        if (! is_array($configured)) {
            throw new RuntimeException('Default usage limits are malformed.');
        }

        $limits = [];
        foreach (self::DIMENSIONS as $dimension) {
            $value = $configured[$dimension] ?? null;
            if ($value !== null && ! is_int($value)) {
                throw new RuntimeException("Default usage limit for {$dimension} must be an integer or null.");
            }
            $limits[$dimension] = $value;
        }

        return $limits;
    }
}
