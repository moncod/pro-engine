<?php

use App\Domain\OpenAi\ChatGptOAuthService;
use App\Domain\OpenAi\OpenAiCredentialResolver;
use App\Models\ChatGptConnection;
use App\Models\ChatGptOAuthTransaction;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'services.chatgpt.enabled' => true,
        'services.chatgpt.callback_url' => 'http://127.0.0.1:8000/settings/chatgpt/callback',
        'services.chatgpt.return_url' => 'http://localhost:8000/settings/chatgpt',
        'services.chatgpt.agent_name' => 'TOR2Build',
    ]);
});

test('authenticated user can start a PKCE ChatGPT plan authorization', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('chatgpt.connect'));

    $response->assertRedirectContains('https://auth.openai.com/api/accounts/authorize');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query)
        ->toMatchArray([
            'client_id' => 'dynamic_agent_client',
            'response_type' => 'code',
            'scope' => 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct',
            'resource' => 'https://api.openai.com/v1',
            'code_challenge_method' => 'S256',
            'agent_name_hint' => 'TOR2Build',
        ])
        ->and($query['redirect_uri'])->toBe('http://127.0.0.1:8000/settings/chatgpt/callback')
        ->and($query['ext_agent_host_id'])->toStartWith('urn:uuid:');

    $transaction = ChatGptOAuthTransaction::query()->sole();
    expect(hash('sha256', $query['state']))->toBe($transaction->state_hash)
        ->and(rtrim(strtr(base64_encode(hash('sha256', $transaction->code_verifier, true)), '+/', '-_'), '='))
        ->toBe($query['code_challenge']);
});

test('callback verifies identity encrypts tokens discovers models refreshes and disconnects', function () {
    [$privateKey, $jwk] = rsaSigningFixture();
    $user = User::factory()->create();
    $start = $this->actingAs($user)->get(route('chatgpt.connect'));
    parse_str((string) parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
    $transaction = ChatGptOAuthTransaction::query()->sole();
    $clientId = 'oaiapp_test_client';
    $idToken = JWT::encode([
        'iss' => 'https://auth.openai.com', 'aud' => $clientId, 'sub' => 'chatgpt-user-1',
        'email' => 'pro@example.com', 'name' => 'Pro User', 'nonce' => $transaction->nonce,
        'iat' => now()->timestamp, 'nbf' => now()->subSecond()->timestamp, 'exp' => now()->addHour()->timestamp,
    ], $privateKey, 'RS256', 'test-key');

    Http::fake(function ($request) use ($jwk, $idToken) {
        if ($request->url() === 'https://auth.openai.com/.well-known/openid-configuration') {
            return Http::response(['jwks_uri' => 'https://auth.openai.com/test-jwks', 'revocation_endpoint' => 'https://auth.openai.com/test-revoke']);
        }
        if ($request->url() === 'https://auth.openai.com/test-jwks') {
            return Http::response(['keys' => [$jwk]]);
        }
        if ($request->url() === 'https://auth.openai.com/api/accounts/oauth/token') {
            if ($request['grant_type'] === 'refresh_token') {
                return Http::response([
                    'access_token' => 'access-secret-rotated', 'refresh_token' => 'refresh-secret-rotated',
                    'id_token' => $idToken, 'token_type' => 'Bearer', 'expires_in' => 3600,
                    'scope' => 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct',
                ]);
            }

            return Http::response([
                'access_token' => 'access-secret-original', 'refresh_token' => 'refresh-secret-original',
                'id_token' => $idToken, 'token_type' => 'Bearer', 'expires_in' => 3600,
                'scope' => 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct',
            ]);
        }
        if ($request->url() === 'https://api.openai.com/v1/models') {
            return Http::response(['models' => [
                ['slug' => 'gpt-test', 'display_name' => 'GPT Test', 'visibility' => 'list'],
                ['slug' => 'hidden', 'display_name' => 'Hidden', 'visibility' => 'hidden'],
            ]]);
        }
        if ($request->url() === 'https://auth.openai.com/test-revoke') {
            return Http::response('', 200);
        }

        return Http::response([], 404);
    });

    $this->get(route('chatgpt.callback', [
        'code' => 'authorization-code', 'state' => $query['state'], 'client_id' => $clientId,
    ]))->assertRedirect('http://localhost:8000/settings/chatgpt?chatgpt=connected');

    $connection = ChatGptConnection::query()->sole();
    expect($connection->user_id)->toBe($user->id)
        ->and($connection->email)->toBe('pro@example.com')
        ->and($connection->model_selection_mode)->toBe('automatic')
        ->and($connection->selected_model)->toBe('gpt-test')
        ->and($connection->canUsePlan())->toBeTrue()
        ->and(DB::table('chatgpt_connections')->value('access_token'))->not->toContain('access-secret-original')
        ->and(DB::table('chatgpt_connections')->value('refresh_token'))->not->toContain('refresh-secret-original');

    $this->actingAs($user)->get(route('chatgpt.edit'))
        ->assertInertia(fn (Assert $page) => $page->component('settings/ChatGpt')
            ->has('connections', 1)
            ->where('connections.0.model_selection_mode', 'automatic')
            ->where('connections.0.selected_model', 'gpt-test')
            ->where('connections.0.resolved_model', 'gpt-test')
            ->where('connections.0.manual_model_unavailable', false)
            ->missing('connections.0.access_token')
            ->missing('connections.0.refresh_token'));

    $this->travel(2)->hours();
    expect($connection->fresh()->expires_at->isPast())->toBeTrue();

    expect(app(ChatGptOAuthService::class)->accessToken($connection->fresh()))->toBe('access-secret-rotated');
    $this->actingAs($user)->delete(route('chatgpt.destroy', $connection))->assertRedirect();
    expect($connection->fresh()->disconnected_at)->not->toBeNull()
        ->and($connection->fresh()->access_token)->toBe('')
        ->and($connection->fresh()->refresh_token)->toBe('');
});

test('user can switch between automatic recommendation and an available manual model', function () {
    $user = User::factory()->create();
    $connection = ChatGptConnection::query()->create([
        'user_id' => $user->id, 'issuer' => 'https://auth.openai.com', 'subject' => 'model-user',
        'client_id' => 'oaiapp_model_user', 'host_id' => (string) Str::uuid(),
        'id_token' => 'id-token', 'access_token' => 'access-token', 'refresh_token' => 'refresh-token',
        'token_type' => 'Bearer', 'scopes' => ['chatgpt.tokens.use.direct'],
        'models' => [
            ['slug' => 'gpt-6-luna', 'display_name' => 'GPT-6 Luna'],
            ['slug' => 'gpt-6.1-sol', 'display_name' => 'GPT-6.1 Sol'],
            ['slug' => 'gpt-6-astra', 'display_name' => 'GPT-6 Astra'],
        ],
        'model_selection_mode' => 'automatic', 'selected_model' => 'gpt-6.1-sol',
        'expires_at' => now()->addHour(),
    ]);

    $this->actingAs($user)->put(route('chatgpt.update', $connection), [
        'mode' => 'manual', 'model' => 'gpt-6-astra',
    ])->assertRedirect();
    expect($connection->fresh()->model_selection_mode)->toBe('manual')
        ->and($connection->fresh()->selected_model)->toBe('gpt-6-astra');

    $this->actingAs($user)->put(route('chatgpt.update', $connection), [
        'mode' => 'automatic', 'model' => null,
    ])->assertRedirect();
    expect($connection->fresh()->model_selection_mode)->toBe('automatic')
        ->and($connection->fresh()->selected_model)->toBe('gpt-6.1-sol');
});

test('missing manual model is preserved and safely resolves to the recommendation with a warning', function () {
    $user = User::factory()->create();
    $connection = ChatGptConnection::query()->create([
        'user_id' => $user->id, 'issuer' => 'https://auth.openai.com', 'subject' => 'missing-model-user',
        'client_id' => 'oaiapp_missing_model', 'host_id' => (string) Str::uuid(),
        'id_token' => 'id-token', 'access_token' => 'access-token', 'refresh_token' => 'refresh-token',
        'token_type' => 'Bearer', 'scopes' => ['chatgpt.tokens.use.direct'],
        'models' => [
            ['slug' => 'gpt-6-astra', 'display_name' => 'GPT-6 Astra'],
            ['slug' => 'gpt-6-luna', 'display_name' => 'GPT-6 Luna'],
        ],
        'model_selection_mode' => 'manual', 'selected_model' => 'retired-model',
        'expires_at' => now()->addHour(),
    ]);

    $this->actingAs($user)->get(route('chatgpt.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('connections.0.model_selection_mode', 'manual')
            ->where('connections.0.selected_model', 'retired-model')
            ->where('connections.0.resolved_model', 'gpt-6-astra')
            ->where('connections.0.manual_model_unavailable', true));

    $credential = app(OpenAiCredentialResolver::class)->resolve($user->id, 'fallback');
    expect($credential->model)->toBe('gpt-6-astra');
});

test('callback rejects a mismatched nonce without storing credentials', function () {
    [$privateKey, $jwk] = rsaSigningFixture();
    $user = User::factory()->create();
    $start = $this->actingAs($user)->get(route('chatgpt.connect'));
    parse_str((string) parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
    $idToken = JWT::encode([
        'iss' => 'https://auth.openai.com', 'aud' => 'oaiapp_test_client', 'sub' => 'chatgpt-user-1',
        'nonce' => 'wrong-nonce', 'iat' => now()->timestamp, 'nbf' => now()->subSecond()->timestamp,
        'exp' => now()->addHour()->timestamp,
    ], $privateKey, 'RS256', 'test-key');
    Http::fake([
        'https://auth.openai.com/api/accounts/oauth/token' => Http::response([
            'access_token' => 'access-secret', 'refresh_token' => 'refresh-secret', 'id_token' => $idToken,
            'expires_in' => 3600, 'scope' => 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct',
        ]),
        'https://auth.openai.com/.well-known/openid-configuration' => Http::response(['jwks_uri' => 'https://auth.openai.com/test-jwks']),
        'https://auth.openai.com/test-jwks' => Http::response(['keys' => [$jwk]]),
    ]);

    $this->get(route('chatgpt.callback', [
        'code' => 'authorization-code', 'state' => $query['state'], 'client_id' => 'oaiapp_test_client',
    ]))->assertRedirect('http://localhost:8000/settings/chatgpt?chatgpt=failed');
    expect(ChatGptConnection::query()->count())->toBe(0);
});

test('a denied authorization consumes its one-time state', function () {
    $user = User::factory()->create();
    $start = $this->actingAs($user)->get(route('chatgpt.connect'));
    parse_str((string) parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->get(route('chatgpt.callback', [
        'error' => 'access_denied', 'state' => $query['state'],
    ]))->assertRedirect('http://localhost:8000/settings/chatgpt?chatgpt=failed');

    expect(ChatGptOAuthTransaction::query()->sole()->consumed_at)->not->toBeNull();
    $this->get(route('chatgpt.callback', [
        'error' => 'access_denied', 'state' => $query['state'],
    ]))->assertRedirect('http://localhost:8000/settings/chatgpt?chatgpt=failed');
    expect(ChatGptConnection::query()->count())->toBe(0);
});

test('a rejected refresh stops using and clears the invalid credential set', function () {
    $user = User::factory()->create();
    $connection = ChatGptConnection::query()->create([
        'user_id' => $user->id, 'issuer' => 'https://auth.openai.com', 'subject' => 'expired-user',
        'client_id' => 'oaiapp_expired', 'host_id' => (string) Str::uuid(),
        'id_token' => 'expired-id-token', 'access_token' => 'expired-access-token',
        'refresh_token' => 'rejected-refresh-token', 'token_type' => 'Bearer',
        'scopes' => ['chatgpt.tokens.use.direct'], 'selected_model' => 'gpt-test',
        'expires_at' => now()->subMinute(),
    ]);
    Http::fake(['https://auth.openai.com/api/accounts/oauth/token' => Http::response([
        'error' => 'invalid_grant',
    ], 400)]);

    expect(fn () => app(ChatGptOAuthService::class)->accessToken($connection))
        ->toThrow(RuntimeException::class, 'session expired or was disconnected');
    $connection->refresh();
    expect($connection->disconnected_at)->not->toBeNull()
        ->and($connection->access_token)->toBe('')
        ->and($connection->refresh_token)->toBe('');
});

/** @return array{0: string, 1: array<string, string>} */
function rsaSigningFixture(): array
{
    $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($resource, $privateKey);
    $details = openssl_pkey_get_details($resource);
    $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

    return [$privateKey, [
        'kty' => 'RSA', 'kid' => 'test-key', 'use' => 'sig', 'alg' => 'RS256',
        'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e']),
    ]];
}
