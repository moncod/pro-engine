<?php

namespace App\Domain\Ai;

final class ExtractionOutputSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $stringList = ['type' => 'array', 'items' => ['type' => 'string']];

        return ['type' => 'object', 'additionalProperties' => false,
            'required' => ['requirements', 'clarifications', 'conflicts', 'coverage'], 'properties' => [
                'requirements' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['type', 'origin', 'title', 'statement', 'acceptance_criteria', 'segment_id', 'quote'],
                    'properties' => ['type' => ['enum' => ['functional', 'nonfunctional', 'business_rule', 'constraint', 'deliverable', 'exclusion']],
                        'origin' => ['enum' => ['tor_evidence', 'ai_proposal']], 'title' => ['type' => 'string'],
                        'statement' => ['type' => 'string'], 'acceptance_criteria' => $stringList,
                        'segment_id' => ['type' => ['string', 'null']], 'quote' => ['type' => ['string', 'null']]]]],
                'clarifications' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['question', 'required_for_approval', 'impacted_segment_ids'],
                    'properties' => ['question' => ['type' => 'string'], 'required_for_approval' => ['type' => 'boolean'],
                        'impacted_segment_ids' => $stringList]]],
                'conflicts' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['kind', 'description', 'segment_ids', 'mandatory'],
                    'properties' => ['kind' => ['enum' => ['contradiction', 'mandatory_stack']], 'description' => ['type' => 'string'],
                        'segment_ids' => $stringList, 'mandatory' => ['type' => 'boolean']]]],
                'coverage' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['segment_id', 'status', 'reason'], 'properties' => ['segment_id' => ['type' => 'string'],
                        'status' => ['enum' => ['extracted', 'needs_review', 'intentionally_excluded']], 'reason' => ['type' => ['string', 'null']]]]],
            ]];
    }
}
