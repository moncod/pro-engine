<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatgpt_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('issuer');
            $table->string('subject');
            $table->string('client_id')->unique();
            $table->uuid('host_id');
            $table->string('email')->nullable();
            $table->string('name')->nullable();
            $table->text('id_token');
            $table->text('access_token');
            $table->text('refresh_token');
            $table->string('token_type', 32)->default('Bearer');
            $table->json('scopes');
            $table->json('models')->nullable();
            $table->string('selected_model')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('earliest_refresh_at')->nullable();
            $table->timestampTz('last_refreshed_at')->nullable();
            $table->timestampTz('disconnected_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'issuer', 'subject']);
            $table->index(['user_id', 'disconnected_at']);
        });

        Schema::create('chatgpt_oauth_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('connection_id')->nullable();
            $table->string('state_hash', 64)->unique();
            $table->text('code_verifier');
            $table->text('nonce');
            $table->text('redirect_uri');
            $table->string('requested_client_id');
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatgpt_oauth_transactions');
        Schema::dropIfExists('chatgpt_connections');
    }
};
