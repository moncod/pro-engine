<?php

namespace App\Domain\Ai;

final class DeterministicMockExtractionProvider implements AiExtractionProvider
{
    public function extract(array $segments, int $outputTokenBudget, ?int $userId = null): AiExtractionResult
    {
        $requirements = [];
        $questions = [];
        $conflicts = [];
        $coverage = [];
        foreach ($segments as $segment) {
            $text = $segment['text'];
            $coverage[] = ['segment_id' => $segment['id'], 'status' => 'extracted', 'reason' => null];
            if (str_contains(strtolower($text), 'must')) {
                $requirements[] = ['type' => 'functional', 'origin' => 'tor_evidence', 'title' => 'Extracted obligation',
                    'statement' => $text, 'acceptance_criteria' => ['The retained obligation is demonstrably satisfied.'],
                    'segment_id' => $segment['id'], 'quote' => $text];
            }
            if (str_contains(strtolower($text), 'to be confirmed')) {
                $questions[] = ['question' => 'Which option should be used for the item marked to be confirmed?',
                    'required_for_approval' => true, 'impacted_segment_ids' => [$segment['id']]];
                $coverage[array_key_last($coverage)]['status'] = 'needs_review';
                $coverage[array_key_last($coverage)]['reason'] = 'Material ambiguity requires a user decision.';
            }
            if (str_contains(strtolower($text), 'must use oracle')) {
                $conflicts[] = ['kind' => 'mandatory_stack', 'description' => 'TOR mandates Oracle while the selected preset uses PostgreSQL.',
                    'segment_ids' => [$segment['id']], 'mandatory' => true];
            }
        }

        return new AiExtractionResult(['requirements' => $requirements, 'clarifications' => $questions,
            'conflicts' => $conflicts, 'coverage' => $coverage]);
    }

    public function name(): string
    {
        return 'deterministic-mock';
    }

    public function model(?int $userId = null): string
    {
        return 'mock-rules-v1';
    }
}
