<?php

namespace App\Domain\Generation;

final class CodingAgentOutputSchema
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['summary', 'requests', 'complete'], 'properties' => [
            'summary' => ['type' => 'string', 'maxLength' => 2000], 'complete' => ['type' => 'boolean'],
            'requests' => ['type' => 'array', 'maxItems' => 8, 'items' => ['type' => 'object', 'additionalProperties' => false,
                'required' => ['tool', 'path', 'content', 'command_id', 'offset', 'limit'], 'properties' => [
                    'tool' => ['enum' => ['read_file', 'write_file', 'delete_file', 'run_command']],
                    'path' => ['type' => ['string', 'null'], 'maxLength' => 240],
                    'content' => ['type' => ['string', 'null'], 'maxLength' => 250000],
                    'command_id' => ['type' => ['string', 'null'], 'maxLength' => 80],
                    'offset' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 250000],
                    'limit' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 50000],
                ]]],
        ]];
    }
}
