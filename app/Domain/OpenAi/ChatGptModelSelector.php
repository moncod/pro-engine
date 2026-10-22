<?php

namespace App\Domain\OpenAi;

use App\Models\ChatGptConnection;

final class ChatGptModelSelector
{
    /** @var list<string> */
    private const RECOMMENDED_PRIORITY = ['gpt-6.1-sol', 'gpt-6-astra', 'gpt-6-luna'];

    public function resolve(ChatGptConnection $connection): ?string
    {
        $available = $this->availableSlugs($connection->models ?? []);
        if ($connection->model_selection_mode === 'manual'
            && is_string($connection->selected_model)
            && in_array($connection->selected_model, $available, true)) {
            return $connection->selected_model;
        }

        return $this->recommended($available);
    }

    public function manualSelectionUnavailable(ChatGptConnection $connection): bool
    {
        return $connection->model_selection_mode === 'manual'
            && is_string($connection->selected_model)
            && $connection->selected_model !== ''
            && ! in_array($connection->selected_model, $this->availableSlugs($connection->models ?? []), true);
    }

    /** @param list<string> $available */
    public function recommended(array $available): ?string
    {
        foreach (self::RECOMMENDED_PRIORITY as $model) {
            if (in_array($model, $available, true)) {
                return $model;
            }
        }

        return $available[0] ?? null;
    }

    /**
     * @param  array<int, mixed>  $models
     * @return list<string>
     */
    private function availableSlugs(array $models): array
    {
        $slugs = [];
        foreach ($models as $model) {
            if (is_array($model) && is_string($model['slug'] ?? null) && $model['slug'] !== '') {
                $slugs[] = $model['slug'];
            }
        }

        return array_values(array_unique($slugs));
    }
}
