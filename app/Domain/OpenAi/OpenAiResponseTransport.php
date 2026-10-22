<?php

namespace App\Domain\OpenAi;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OpenAiResponseTransport
{
    public function __construct(
        private readonly OpenAiCredentialResolver $credentials,
        private readonly ChatGptOAuthService $chatGpt,
    ) {}

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function send(int $userId, string $fallbackModel, array $payload): array
    {
        $credential = $this->credentials->resolve($userId, $fallbackModel);
        $payload['model'] = $credential->model;
        $payload['store'] = false;
        if ($credential->usesChatGptPlan) {
            $payload['stream'] = true;
            $payload['stream_options'] = ['include_obfuscation' => false];
        }

        $response = Http::withToken($credential->token)->acceptJson()
            ->timeout((int) config('services.openai.timeout', 60))
            ->post('https://api.openai.com/v1/responses', $payload);
        if (! $response->successful()) {
            $errorCode = $response->json('error.code');
            if ($credential->usesChatGptPlan && $credential->connectionId
                && ($response->status() === 401 || $errorCode === 'subscription_sharing_not_enabled')) {
                $this->chatGpt->invalidateConnection($credential->connectionId);
            }

            throw $this->requestException($response);
        }

        if (! $credential->usesChatGptPlan) {
            $body = $response->json();
            if (! is_array($body)) {
                throw new RuntimeException('OpenAI returned an invalid response.');
            }

            return $body;
        }

        return $this->completedStreamResponse($response->body());
    }

    /** @return array<string, mixed> */
    private function completedStreamResponse(string $stream): array
    {
        $completed = null;
        /** @var array<int, array<int, string>> $outputText */
        $outputText = [];
        foreach (preg_split('/\r?\n/', $stream) ?: [] as $line) {
            if (! str_starts_with($line, 'data:')) {
                continue;
            }
            $data = trim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                continue;
            }
            $event = json_decode($data, true);
            if (! is_array($event)) {
                continue;
            }
            if (($event['type'] ?? null) === 'response.failed') {
                throw new RuntimeException('ChatGPT plan inference failed. Reconnect the account or review its usage limit.');
            }
            if (($event['type'] ?? null) === 'response.incomplete') {
                throw new RuntimeException('ChatGPT plan inference ended before completing.');
            }
            if (($event['type'] ?? null) === 'response.output_text.delta' && is_string($event['delta'] ?? null)) {
                $outputIndex = is_int($event['output_index'] ?? null) ? $event['output_index'] : 0;
                $contentIndex = is_int($event['content_index'] ?? null) ? $event['content_index'] : 0;
                $outputText[$outputIndex][$contentIndex] = ($outputText[$outputIndex][$contentIndex] ?? '').$event['delta'];
            }
            if (($event['type'] ?? null) === 'response.output_text.done' && is_string($event['text'] ?? null)) {
                $outputIndex = is_int($event['output_index'] ?? null) ? $event['output_index'] : 0;
                $contentIndex = is_int($event['content_index'] ?? null) ? $event['content_index'] : 0;
                $outputText[$outputIndex][$contentIndex] = $event['text'];
            }
            if (($event['type'] ?? null) === 'response.completed' && is_array($event['response'] ?? null)) {
                $completed = $event['response'];
            } elseif (($event['status'] ?? null) === 'completed' && isset($event['output'])) {
                $completed = $event;
            }
        }
        if (! is_array($completed)) {
            throw new RuntimeException('ChatGPT plan inference ended without a completed response.');
        }

        if ($outputText !== [] && ! $this->hasOutputText($completed)) {
            ksort($outputText);
            $completed['output'] = [];
            foreach ($outputText as $content) {
                ksort($content);
                $completed['output'][] = [
                    'type' => 'message',
                    'content' => array_map(
                        fn (string $text): array => ['type' => 'output_text', 'text' => $text],
                        array_values($content),
                    ),
                ];
            }
        }

        return $completed;
    }

    /** @param array<string, mixed> $response */
    private function hasOutputText(array $response): bool
    {
        foreach ($response['output'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            foreach ($item['content'] ?? [] as $content) {
                if (is_array($content) && ($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function requestException(Response $response): RuntimeException
    {
        $code = $response->json('error.code');

        return match ($code) {
            'subscription_sharing_usage_limit_exceeded' => new RuntimeException('The ChatGPT plan usage limit has been reached.'),
            'subscription_sharing_not_enabled' => new RuntimeException('Enable ChatGPT plan usage for this connection.'),
            'subscription_sharing_unsupported_capability' => new RuntimeException('The selected ChatGPT model does not support this request.'),
            default => new RuntimeException('OpenAI request failed with HTTP '.$response->status().'.'),
        };
    }
}
