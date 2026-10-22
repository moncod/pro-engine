<?php

namespace App\Domain\OpenAi;

use App\Models\ChatGptConnection;
use RuntimeException;

final class OpenAiCredentialResolver
{
    public function __construct(
        private readonly ChatGptOAuthService $chatGpt,
        private readonly ChatGptModelSelector $models,
    ) {}

    public function resolve(int $userId, string $fallbackModel): OpenAiCredential
    {
        $mode = (string) config('services.openai.auth_mode', 'auto');
        if (in_array($mode, ['auto', 'chatgpt'], true)) {
            $connection = ChatGptConnection::query()
                ->where('user_id', $userId)->whereNull('disconnected_at')->latest('updated_at')->first();
            if ($connection?->canUsePlan()) {
                $model = $this->models->resolve($connection);
                if (! $model) {
                    throw new RuntimeException('Refresh the ChatGPT model list and select a model before continuing.');
                }

                return new OpenAiCredential(
                    $this->chatGpt->accessToken($connection),
                    $model,
                    true,
                    $connection->id,
                );
            }
            if ($mode === 'chatgpt') {
                throw new RuntimeException('Connect a ChatGPT account with plan usage before continuing.');
            }
        }

        $key = (string) config('services.openai.api_key');
        if ($key === '') {
            throw new RuntimeException('Connect ChatGPT plan usage or configure OPENAI_API_KEY before continuing.');
        }

        return new OpenAiCredential($key, $fallbackModel, false);
    }
}
