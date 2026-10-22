<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<int, string>|null $scopes
 * @property array<int, array{slug: string, display_name: string}>|null $models
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $earliest_refresh_at
 * @property CarbonImmutable|null $last_refreshed_at
 * @property CarbonImmutable|null $disconnected_at
 */
final class ChatGptConnection extends Model
{
    use HasUuids;

    protected $table = 'chatgpt_connections';

    protected $fillable = [
        'user_id', 'issuer', 'subject', 'client_id', 'host_id', 'email', 'name',
        'id_token', 'access_token', 'refresh_token', 'token_type', 'scopes',
        'models', 'model_selection_mode', 'selected_model', 'expires_at', 'earliest_refresh_at',
        'last_refreshed_at', 'disconnected_at',
    ];

    protected $hidden = ['id_token', 'access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'id_token' => 'encrypted',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes' => 'array',
            'models' => 'array',
            'expires_at' => 'immutable_datetime',
            'earliest_refresh_at' => 'immutable_datetime',
            'last_refreshed_at' => 'immutable_datetime',
            'disconnected_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canUsePlan(): bool
    {
        return $this->disconnected_at === null
            && in_array('chatgpt.tokens.use.direct', $this->scopes ?? [], true);
    }
}
