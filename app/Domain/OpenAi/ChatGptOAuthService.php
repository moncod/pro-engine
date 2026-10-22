<?php

namespace App\Domain\OpenAi;

use App\Models\ChatGptConnection;
use App\Models\ChatGptOAuthTransaction;
use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class ChatGptOAuthService
{
    private const SCOPES = 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct';

    public function __construct(private readonly ChatGptModelSelector $modelSelector) {}

    public function authorizationUrl(User $user, ?ChatGptConnection $connection = null): string
    {
        if (! config('services.chatgpt.enabled')) {
            throw new RuntimeException('Sign in with ChatGPT is disabled.');
        }
        if ($connection && ($connection->user_id !== $user->id || $connection->disconnected_at !== null)) {
            throw new RuntimeException('The selected ChatGPT connection is not available.');
        }

        $state = $this->randomValue();
        $nonce = $this->randomValue();
        $verifier = $this->randomValue(64);
        $requestedClientId = $connection?->client_id;
        if (! $requestedClientId) {
            $requestedClientId = ChatGptOAuthTransaction::query()
                ->where('user_id', $user->id)
                ->whereNull('connection_id')
                ->where('requested_client_id', 'like', 'oaiapp\_%')
                ->latest()
                ->value('requested_client_id') ?? 'dynamic_agent_client';
        }
        $redirectUri = (string) config('services.chatgpt.callback_url');

        ChatGptOAuthTransaction::query()->create([
            'user_id' => $user->id,
            'connection_id' => $connection?->id,
            'state_hash' => hash('sha256', $state),
            'code_verifier' => $verifier,
            'nonce' => $nonce,
            'redirect_uri' => $redirectUri,
            'requested_client_id' => $requestedClientId,
            'expires_at' => now()->addMinutes(10),
        ]);

        $parameters = [
            'client_id' => $requestedClientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'scope' => self::SCOPES,
            'resource' => config('services.chatgpt.resource'),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge_method' => 'S256',
            'code_challenge' => $this->base64Url(hash('sha256', $verifier, true)),
            'ext_agent_host_id' => 'urn:uuid:'.$this->hostId(),
        ];

        if ($connection) {
            $parameters['id_token_hint'] = $connection->id_token;
            if ($connection->email) {
                $parameters['login_hint'] = $connection->email;
            }
        } elseif ($requestedClientId === 'dynamic_agent_client') {
            $parameters['agent_name_hint'] = config('services.chatgpt.agent_name');
        }

        return config('services.chatgpt.authorization_url').'?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, string|null> $query */
    public function complete(array $query): ChatGptConnection
    {
        $state = (string) ($query['state'] ?? '');
        if ($state === '') {
            throw new RuntimeException('The ChatGPT callback is missing state.');
        }
        $transaction = ChatGptOAuthTransaction::query()
            ->where('state_hash', hash('sha256', $state))
            ->first();
        if (! $transaction) {
            throw new RuntimeException('The ChatGPT authorization state was not found.');
        }
        if ($transaction->consumed_at) {
            throw new RuntimeException('The ChatGPT authorization state was already consumed.');
        }
        if ($transaction->expires_at->isPast()) {
            throw new RuntimeException('The ChatGPT authorization state expired.');
        }
        $claimed = ChatGptOAuthTransaction::query()
            ->whereKey($transaction->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->update(['consumed_at' => now()]);
        if ($claimed !== 1) {
            throw new RuntimeException('The ChatGPT authorization state could not be claimed.');
        }
        $transaction->consumed_at = now();
        if (($query['error'] ?? null) !== null) {
            throw new RuntimeException('ChatGPT authorization was not granted.');
        }
        $code = (string) ($query['code'] ?? '');
        if ($code === '') {
            throw new RuntimeException('The ChatGPT callback is missing an authorization code.');
        }

        $returnedClientId = (string) ($query['client_id'] ?? '');
        if ($transaction->requested_client_id === 'dynamic_agent_client') {
            if ($returnedClientId === '' || ! str_starts_with($returnedClientId, 'oaiapp_')) {
                throw new RuntimeException('ChatGPT did not return an issued client ID.');
            }
            $clientId = $returnedClientId;
            $transaction->update(['requested_client_id' => $clientId]);
        } else {
            if ($returnedClientId !== '' && ! hash_equals($transaction->requested_client_id, $returnedClientId)) {
                throw new RuntimeException('ChatGPT returned a different client ID.');
            }
            $clientId = $transaction->requested_client_id;
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post(config('services.chatgpt.token_url'), [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'code' => $code,
            'code_verifier' => $transaction->code_verifier,
            'redirect_uri' => $transaction->redirect_uri,
            'resource' => config('services.chatgpt.resource'),
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('ChatGPT token exchange failed with HTTP '.$response->status().'.');
        }
        $tokens = $response->json();
        if (! is_array($tokens) || ! is_string($tokens['id_token'] ?? null)) {
            throw new RuntimeException('ChatGPT returned an invalid token response.');
        }
        $identity = $this->validateIdToken($tokens['id_token'], $clientId, $transaction->nonce);
        $scopes = array_values(array_filter(explode(' ', (string) ($tokens['scope'] ?? ''))));
        if (! in_array('chatgpt.tokens.use.direct', $scopes, true)) {
            throw new RuntimeException('ChatGPT plan usage permission was not granted.');
        }
        foreach (['access_token', 'refresh_token'] as $field) {
            if (! is_string($tokens[$field] ?? null) || $tokens[$field] === '') {
                throw new RuntimeException('ChatGPT did not return the required credentials.');
            }
        }

        $existing = ChatGptConnection::query()
            ->where('user_id', $transaction->user_id)
            ->where('issuer', $identity['issuer'])
            ->where('subject', $identity['subject'])
            ->first();
        if ($transaction->connection_id && (! $existing || $existing->id !== $transaction->connection_id)) {
            throw new RuntimeException('The returned ChatGPT identity does not match the selected connection.');
        }

        return ChatGptConnection::query()->updateOrCreate(
            ['user_id' => $transaction->user_id, 'issuer' => $identity['issuer'], 'subject' => $identity['subject']],
            [
                'client_id' => $clientId,
                'host_id' => $this->hostId(),
                'email' => $identity['email'],
                'name' => $identity['name'],
                'id_token' => $tokens['id_token'],
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'token_type' => $tokens['token_type'] ?? 'Bearer',
                'scopes' => $scopes,
                'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'earliest_refresh_at' => $this->earliestRefreshAt($tokens['earliest_refresh_at'] ?? null),
                'last_refreshed_at' => now(),
                'disconnected_at' => null,
            ],
        );
    }

    public function accessToken(ChatGptConnection $connection): string
    {
        if (! $connection->canUsePlan()) {
            throw new RuntimeException('The ChatGPT connection is not authorized for plan usage.');
        }
        if ($connection->expires_at->isAfter(now()->addMinutes(2))) {
            return $connection->access_token;
        }

        return Cache::lock('chatgpt-token-refresh:'.$connection->id, 30)->block(10, function () use ($connection): string {
            $connection->refresh();
            if ($connection->expires_at->isAfter(now()->addMinutes(2))) {
                return $connection->access_token;
            }
            if ($connection->earliest_refresh_at?->isFuture()) {
                throw new RuntimeException('ChatGPT requested that token refresh be retried later.');
            }
            $response = Http::asForm()->acceptJson()->timeout(30)->post(config('services.chatgpt.token_url'), [
                'grant_type' => 'refresh_token',
                'client_id' => $connection->client_id,
                'refresh_token' => $connection->refresh_token,
                'resource' => config('services.chatgpt.resource'),
            ]);
            if (! $response->successful()) {
                if (in_array($response->status(), [400, 401, 403], true)) {
                    $this->clearCredentials($connection);
                }
                throw new RuntimeException('The ChatGPT session expired or was disconnected. Please connect it again.');
            }
            $tokens = $response->json();
            if (! is_array($tokens) || ! is_string($tokens['access_token'] ?? null) || ! is_string($tokens['refresh_token'] ?? null)) {
                throw new RuntimeException('ChatGPT returned an invalid refresh response.');
            }
            $scopes = $connection->scopes ?? [];
            if (array_key_exists('scope', $tokens)) {
                if (! is_string($tokens['scope'])) {
                    throw new RuntimeException('ChatGPT returned an invalid refresh response.');
                }
                $scopes = array_values(array_filter(explode(' ', $tokens['scope'])));
                if (! in_array('chatgpt.tokens.use.direct', $scopes, true)) {
                    $this->clearCredentials($connection);
                    throw new RuntimeException('ChatGPT plan usage permission was revoked. Please connect it again.');
                }
            }
            $connection->update([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'scopes' => $scopes,
                'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'earliest_refresh_at' => $this->earliestRefreshAt($tokens['earliest_refresh_at'] ?? null),
                'last_refreshed_at' => now(),
            ]);

            return $tokens['access_token'];
        });
    }

    /** @return list<array{slug: string, display_name: string}> */
    public function refreshModels(ChatGptConnection $connection): array
    {
        $response = Http::withToken($this->accessToken($connection))->acceptJson()->timeout(30)
            ->get(config('services.chatgpt.resource').'/models');
        if (! $response->successful()) {
            if (in_array($response->status(), [401, 403], true)) {
                $this->clearCredentials($connection);
            }
            throw new RuntimeException('Unable to load models for this ChatGPT account.');
        }
        $modelPayload = $response->json('models');
        $models = [];
        if (is_array($modelPayload)) {
            foreach ($modelPayload as $model) {
                if (is_array($model) && ($model['visibility'] ?? null) === 'list'
                    && is_string($model['slug'] ?? null) && is_string($model['display_name'] ?? null)) {
                    $models[] = ['slug' => $model['slug'], 'display_name' => $model['display_name']];
                }
            }
        }
        $available = array_column($models, 'slug');
        $selected = $connection->model_selection_mode === 'manual'
            ? $connection->selected_model
            : $this->modelSelector->recommended($available);
        $connection->update(['models' => $models, 'selected_model' => $selected]);

        return $models;
    }

    public function invalidateConnection(string $connectionId): void
    {
        $connection = ChatGptConnection::query()->find($connectionId);
        if ($connection && $connection->disconnected_at === null) {
            $this->clearCredentials($connection);
        }
    }

    public function disconnect(ChatGptConnection $connection): bool
    {
        $confirmed = false;
        try {
            $metadata = $this->metadata();
            $endpoint = $metadata['revocation_endpoint'] ?? config('services.chatgpt.revocation_url');
            $response = Http::asForm()->timeout(15)->post($endpoint, [
                'token' => $connection->refresh_token,
                'token_type_hint' => 'refresh_token',
                'client_id' => $connection->client_id,
            ]);
            $confirmed = $response->successful();
        } finally {
            $this->clearCredentials($connection);
        }

        return $confirmed;
    }

    /** @return array{issuer: string, subject: string, email: ?string, name: ?string} */
    private function validateIdToken(string $token, string $clientId, string $nonce): array
    {
        $metadata = $this->metadata();
        $jwks = Cache::remember('chatgpt-openid-jwks', now()->addHour(), function () use ($metadata): array {
            $response = Http::acceptJson()->timeout(15)->get($metadata['jwks_uri']);
            if (! $response->successful() || ! is_array($response->json())) {
                throw new RuntimeException('Unable to load OpenAI signing keys.');
            }

            return $response->json();
        });
        $claims = (array) JWT::decode($token, JWK::parseKeySet($jwks));
        $audience = (array) ($claims['aud'] ?? []);
        if (! hash_equals(rtrim((string) config('services.chatgpt.issuer'), '/'), rtrim((string) ($claims['iss'] ?? ''), '/'))
            || ! in_array($clientId, $audience, true)
            || ! is_string($claims['sub'] ?? null)
            || ! is_string($claims['nonce'] ?? null)
            || ! hash_equals($nonce, $claims['nonce'])) {
            throw new RuntimeException('ChatGPT returned an invalid identity token.');
        }

        return [
            'issuer' => (string) $claims['iss'],
            'subject' => $claims['sub'],
            'email' => is_string($claims['email'] ?? null) ? $claims['email'] : null,
            'name' => is_string($claims['name'] ?? null) ? $claims['name'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function metadata(): array
    {
        return Cache::remember('chatgpt-openid-configuration', now()->addHour(), function (): array {
            $response = Http::acceptJson()->timeout(15)->get('https://auth.openai.com/.well-known/openid-configuration');
            if (! $response->successful() || ! is_array($response->json()) || ! is_string($response->json('jwks_uri'))) {
                throw new RuntimeException('Unable to load OpenAI authorization metadata.');
            }

            return $response->json();
        });
    }

    private function hostId(): string
    {
        $path = storage_path('app/private/chatgpt-host-id');
        if (is_file($path)) {
            $value = trim((string) file_get_contents($path));
            if (Str::isUuid($value)) {
                return $value;
            }
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        $value = (string) Str::uuid();
        file_put_contents($path, $value, LOCK_EX);
        chmod($path, 0600);

        return $value;
    }

    private function randomValue(int $bytes = 32): string
    {
        if ($bytes < 1) {
            throw new RuntimeException('Random value length must be positive.');
        }

        return $this->base64Url(random_bytes($bytes));
    }

    private function earliestRefreshAt(mixed $value): ?\DateTimeInterface
    {
        if (! is_numeric($value)) {
            return null;
        }
        $numeric = (int) $value;

        return $numeric > 1_000_000_000
            ? now()->setTimestamp($numeric)
            : now()->addSeconds(max(0, $numeric));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function clearCredentials(ChatGptConnection $connection): void
    {
        $connection->update([
            'id_token' => '', 'access_token' => '', 'refresh_token' => '',
            'models' => null, 'selected_model' => null, 'disconnected_at' => now(),
        ]);
    }
}
