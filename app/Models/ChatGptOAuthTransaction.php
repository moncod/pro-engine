<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 */
final class ChatGptOAuthTransaction extends Model
{
    use HasUuids;

    protected $table = 'chatgpt_oauth_transactions';

    protected $fillable = [
        'user_id', 'connection_id', 'state_hash', 'code_verifier', 'nonce',
        'redirect_uri', 'requested_client_id', 'expires_at', 'consumed_at',
    ];

    protected $hidden = ['state_hash', 'code_verifier', 'nonce'];

    protected function casts(): array
    {
        return [
            'code_verifier' => 'encrypted',
            'nonce' => 'encrypted',
            'redirect_uri' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
