<?php

namespace App\Http\Controllers\Settings;

use App\Domain\OpenAi\ChatGptModelSelector;
use App\Domain\OpenAi\ChatGptOAuthService;
use App\Http\Controllers\Controller;
use App\Models\ChatGptConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class ChatGptConnectionController extends Controller
{
    public function edit(Request $request, ChatGptModelSelector $models): Response
    {
        $connections = ChatGptConnection::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('disconnected_at')
            ->latest('updated_at')
            ->get()
            ->map(fn (ChatGptConnection $connection): array => [
                'id' => $connection->id,
                'email' => $connection->email,
                'name' => $connection->name,
                'connected' => $connection->canUsePlan(),
                'expires_at' => $connection->expires_at?->toIso8601String(),
                'models' => $connection->models ?? [],
                'model_selection_mode' => $connection->model_selection_mode,
                'selected_model' => $connection->selected_model,
                'resolved_model' => $models->resolve($connection),
                'manual_model_unavailable' => $models->manualSelectionUnavailable($connection),
            ]);

        return Inertia::render('settings/ChatGpt', [
            'enabled' => (bool) config('services.chatgpt.enabled'),
            'connections' => $connections,
            'status' => $request->session()->pull('chatgpt_status'),
            'error' => $request->session()->pull('chatgpt_error'),
        ]);
    }

    public function connect(Request $request, ChatGptOAuthService $oauth): RedirectResponse
    {
        return redirect()->away($oauth->authorizationUrl($request->user()));
    }

    public function reconnect(Request $request, ChatGptConnection $connection, ChatGptOAuthService $oauth): RedirectResponse
    {
        $this->owned($request, $connection);

        return redirect()->away($oauth->authorizationUrl($request->user(), $connection));
    }

    public function callback(Request $request, ChatGptOAuthService $oauth): RedirectResponse
    {
        $returnUrl = (string) config('services.chatgpt.return_url');
        try {
            $connection = $oauth->complete($request->only(['code', 'state', 'client_id', 'scope', 'error']));
            try {
                $oauth->refreshModels($connection);
            } catch (Throwable $exception) {
                report($exception);

                return redirect()->away($returnUrl.'?chatgpt=connected_no_models');
            }

            return redirect()->away($returnUrl.'?chatgpt=connected');
        } catch (Throwable $exception) {
            Log::warning('ChatGPT connection failed.', [
                'exception' => $exception::class,
                'reason' => $this->safeFailureReason($exception),
                'has_code' => $request->filled('code'),
                'has_client_id' => $request->filled('client_id'),
                'has_scope' => $request->filled('scope'),
                'oauth_error' => $request->filled('error') ? (string) $request->query('error') : null,
                'state_fingerprint' => $request->filled('state')
                    ? substr(hash('sha256', (string) $request->query('state')), 0, 12)
                    : null,
                'state_length' => strlen((string) $request->query('state', '')),
            ]);

            return redirect()->away($returnUrl.'?chatgpt=failed');
        }
    }

    public function models(Request $request, ChatGptConnection $connection, ChatGptOAuthService $oauth): RedirectResponse
    {
        $this->owned($request, $connection);
        try {
            $oauth->refreshModels($connection);

            return back()->with('chatgpt_status', 'models_refreshed');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('chatgpt_error', 'models_failed');
        }
    }

    public function update(Request $request, ChatGptConnection $connection, ChatGptModelSelector $models): RedirectResponse
    {
        $this->owned($request, $connection);
        $availableModels = array_column($connection->models ?? [], 'slug');
        $data = $request->validate([
            'mode' => ['required', Rule::in(['automatic', 'manual'])],
            'model' => [Rule::requiredIf($request->input('mode') === 'manual'), 'nullable', 'string', Rule::in($availableModels)],
        ]);
        $connection->update([
            'model_selection_mode' => $data['mode'],
            'selected_model' => $data['mode'] === 'automatic'
                ? $models->recommended($availableModels)
                : $data['model'],
        ]);

        return back()->with('chatgpt_status', 'model_updated');
    }

    public function destroy(Request $request, ChatGptConnection $connection, ChatGptOAuthService $oauth): RedirectResponse
    {
        $this->owned($request, $connection);
        $confirmed = $oauth->disconnect($connection);

        return back()->with('chatgpt_status', $confirmed ? 'disconnected' : 'disconnected_unconfirmed');
    }

    private function owned(Request $request, ChatGptConnection $connection): void
    {
        abort_unless($connection->user_id === $request->user()->id && $connection->disconnected_at === null, 404);
    }

    private function safeFailureReason(Throwable $exception): string
    {
        $message = $exception->getMessage();

        return match (true) {
            str_contains($message, 'missing state') => 'missing_state',
            str_contains($message, 'invalid or expired') => 'invalid_or_expired_state',
            str_contains($message, 'state was not found') => 'state_not_found',
            str_contains($message, 'state was already consumed') => 'state_already_consumed',
            str_contains($message, 'state expired') => 'state_expired',
            str_contains($message, 'state could not be claimed') => 'state_claim_race',
            str_contains($message, 'was not granted') => 'access_denied',
            str_contains($message, 'missing an authorization code') => 'missing_code',
            str_contains($message, 'issued client ID') => 'missing_issued_client_id',
            str_contains($message, 'different client ID') => 'client_id_mismatch',
            str_contains($message, 'token exchange failed') => 'token_exchange_http',
            str_contains($message, 'invalid token response') => 'invalid_token_response',
            str_contains($message, 'invalid identity token') => 'invalid_identity_token',
            str_contains($message, 'plan usage permission') => 'plan_scope_missing',
            str_contains($message, 'required credentials') => 'required_credentials_missing',
            str_contains($message, 'identity does not match') => 'identity_mismatch',
            str_contains($message, 'authorization metadata') => 'openid_metadata_unavailable',
            str_contains($message, 'signing keys') => 'jwks_unavailable',
            default => 'unexpected',
        };
    }
}
