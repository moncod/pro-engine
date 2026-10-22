<?php

namespace App\Domain\Generation;

use App\Models\Project;
use App\Models\SpecificationSnapshot;
use Illuminate\Support\Str;
use RuntimeException;

final class PresetInputFactory
{
    /** @return array<string, mixed> */
    public function fromSnapshot(Project $project, SpecificationSnapshot $snapshot): array
    {
        $slug = Str::slug($project->name);
        if (! preg_match('/^[a-z][a-z0-9-]{1,62}$/', $slug)) {
            $slug = 'project-'.strtolower(substr(str_replace('-', '', $project->id), 0, 12));
        }

        $requirements = collect($this->requirements($snapshot))->map(fn (array $requirement): array => [
            'id' => $requirement['id'],
            'code' => $requirement['code'],
            'implementation' => 'ai_task_required',
            'statement' => $requirement['statement'],
            'acceptance_criteria' => $requirement['acceptance_criteria'],
        ])->values()->all();

        $entities = $snapshot->snapshot['entities'] ?? [];
        if (! is_array($entities)) {
            throw new RuntimeException('Approved snapshot entities are malformed.');
        }
        if ($entities === []) {
            $entities = $this->defaultEntities();
        }

        return [
            'fixture' => null,
            'snapshot_id' => $snapshot->id,
            'snapshot_hash' => $snapshot->content_hash,
            'technical_contract_approval_id' => $snapshot->id,
            'project' => ['id' => $project->id, 'name' => $project->name, 'slug' => $slug],
            'ui_configuration' => $this->uiConfiguration($snapshot, $project),
            'generation_configuration' => $this->generationConfiguration($snapshot),
            'language' => 'en',
            'modules' => ['auth', 'provinces', 'assets'],
            'permission_model' => 'province_scoped',
            'roles' => ['admin', 'staff'],
            'requirements' => $requirements,
            'entities' => $entities,
        ];
    }

    /** @return array<string, mixed> */
    private function generationConfiguration(SpecificationSnapshot $snapshot): array
    {
        $configuration = $snapshot->snapshot['stack']['generation_configuration'] ?? null;
        if (! is_array($configuration)) {
            throw new RuntimeException('Approved snapshot generation configuration is malformed.');
        }

        return $configuration;
    }

    /** @return array<string, mixed> */
    private function uiConfiguration(SpecificationSnapshot $snapshot, Project $project): array
    {
        $ui = $snapshot->snapshot['stack']['ui_configuration'] ?? null;
        if (! is_array($ui)) {
            throw new RuntimeException('Approved snapshot UI configuration is malformed.');
        }

        $branding = is_array($ui['branding'] ?? null) ? $ui['branding'] : [
            'name' => $ui['brand_name'] ?? $project->name,
            'logo' => $ui['logo'] ?? null,
        ];

        return [
            'layout' => $ui['layout'] ?? null,
            'primary_color' => $ui['primary_color'] ?? null,
            'brand_name' => $branding['name'] ?? $project->name,
            'logo' => $ui['logo'] ?? null,
            'branding' => $branding,
            'navigation' => $ui['navigation'] ?? null,
            'appearance' => $ui['appearance'] ?? null,
            'density' => $ui['density'] ?? null,
            'languages' => $ui['languages'] ?? null,
            'configuration_version' => $ui['configuration_version'] ?? null,
            'surfaces' => $ui['surfaces'] ?? null,
            'recommendation' => $ui['recommendation'] ?? null,
        ];
    }

    /**
     * @return list<array{
     *     name: string,
     *     table: string,
     *     fields: list<array<string, bool|string|array<string, string>>>
     * }>
     */
    private function defaultEntities(): array
    {
        return [
            [
                'name' => 'Province',
                'table' => 'provinces',
                'fields' => [
                    ['name' => 'name', 'type' => 'string', 'nullable' => false],
                    ['name' => 'code', 'type' => 'string', 'nullable' => false, 'unique' => true],
                ],
            ],
            [
                'name' => 'Asset',
                'table' => 'assets',
                'fields' => [
                    ['name' => 'province_id', 'type' => 'uuid', 'nullable' => false,
                        'relation' => ['type' => 'belongs_to', 'target' => 'Province']],
                    ['name' => 'asset_code', 'type' => 'string', 'nullable' => false, 'unique' => true],
                    ['name' => 'name', 'type' => 'string', 'nullable' => false],
                    ['name' => 'description', 'type' => 'text', 'nullable' => true],
                    ['name' => 'acquired_on', 'type' => 'date', 'nullable' => true],
                ],
            ],
        ];
    }

    /**
     * @return list<array{
     *     id: string,
     *     code: string,
     *     statement: string,
     *     acceptance_criteria: list<string>
     * }>
     */
    private function requirements(SpecificationSnapshot $snapshot): array
    {
        $requirements = $snapshot->snapshot['requirements'] ?? null;
        if (! is_array($requirements)) {
            throw new RuntimeException('Approved snapshot requirements are malformed.');
        }

        $normalized = [];
        foreach ($requirements as $requirement) {
            if (! is_array($requirement)
                || ! is_string($requirement['id'] ?? null)
                || ! is_string($requirement['code'] ?? null)
                || ! is_string($requirement['statement'] ?? null)
                || ! is_array($requirement['acceptance_criteria'] ?? null)
                || array_filter($requirement['acceptance_criteria'], fn (mixed $criterion): bool => ! is_string($criterion)) !== []) {
                throw new RuntimeException('Approved snapshot contains a malformed generation requirement.');
            }
            $normalized[] = [
                'id' => $requirement['id'],
                'code' => $requirement['code'],
                'statement' => $requirement['statement'],
                'acceptance_criteria' => array_values($requirement['acceptance_criteria']),
            ];
        }

        return $normalized;
    }
}
