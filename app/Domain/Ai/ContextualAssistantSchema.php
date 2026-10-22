<?php

namespace App\Domain\Ai;

final class ContextualAssistantSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $nullableString = ['type' => ['string', 'null']];

        return ['type' => 'object', 'additionalProperties' => false,
            'required' => ['answer', 'assumptions', 'references', 'proposed_change'], 'properties' => [
                'answer' => ['type' => 'string'],
                'assumptions' => ['type' => 'array', 'items' => ['type' => 'string']],
                'references' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                    'required' => ['requirement_code', 'source_segment_id', 'quote'], 'properties' => [
                        'requirement_code' => $nullableString, 'source_segment_id' => $nullableString, 'quote' => $nullableString,
                    ]]],
                'proposed_change' => ['type' => ['object', 'null'], 'additionalProperties' => false,
                    'required' => ['requirement_id', 'title', 'statement', 'acceptance_criteria', 'rationale'], 'properties' => [
                        'requirement_id' => $nullableString, 'title' => $nullableString, 'statement' => $nullableString,
                        'acceptance_criteria' => ['type' => 'array', 'items' => ['type' => 'string']], 'rationale' => $nullableString,
                    ]],
            ]];
    }
}
