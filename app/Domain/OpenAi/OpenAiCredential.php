<?php

namespace App\Domain\OpenAi;

final readonly class OpenAiCredential
{
    public function __construct(
        public string $token,
        public string $model,
        public bool $usesChatGptPlan,
        public ?string $connectionId = null,
    ) {}
}
