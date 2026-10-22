<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_versions', fn (Blueprint $table) => $table->timestamp('expires_at')->nullable()->index());
        Schema::table('artifact_versions', fn (Blueprint $table) => $table->timestamp('expires_at')->nullable()->index());
        Schema::table('document_artifacts', fn (Blueprint $table) => $table->timestamp('expires_at')->nullable()->index());
        Schema::table('generation_artifacts', fn (Blueprint $table) => $table->timestamp('expires_at')->nullable()->index());
        Schema::create('usage_limits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id')->nullable();
            $table->unsignedBigInteger('model_tokens_limit')->nullable();
            $table->unsignedBigInteger('extraction_units_limit')->nullable();
            $table->unsignedBigInteger('sandbox_seconds_limit')->nullable();
            $table->unsignedBigInteger('stored_bytes_limit')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'project_id']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('usage_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->string('source_type', 80);
            $table->uuid('source_id');
            $table->string('idempotency_key', 200)->unique();
            $table->json('reserved');
            $table->json('reconciled')->nullable();
            $table->string('status', 24)->default('active');
            $table->string('measurement_status', 24)->default('pending');
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
            $table->index(['project_id', 'status']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });

        Schema::create('usage_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('usage_reservation_id')->nullable();
            $table->string('source_type', 80);
            $table->uuid('source_id');
            $table->string('deduplication_key', 200)->unique();
            $table->string('measurement_status', 24);
            $table->unsignedBigInteger('model_input_tokens')->default(0);
            $table->unsignedBigInteger('model_output_tokens')->default(0);
            $table->unsignedBigInteger('extraction_units')->default(0);
            $table->unsignedBigInteger('sandbox_seconds')->default(0);
            $table->unsignedBigInteger('stored_bytes')->default(0);
            $table->json('provider_metadata')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'created_at']);
            $table->index(['project_id', 'created_at']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('usage_reservation_id')->references('id')->on('usage_reservations')->nullOnDelete();
        });

        Schema::create('retention_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id')->nullable();
            $table->json('retention_days');
            $table->boolean('enabled')->default(false);
            $table->foreignId('updated_by')->constrained('users');
            $table->timestamps();
            $table->unique(['workspace_id', 'project_id']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('tenant_deletion_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('status', 32)->default('requested');
            $table->json('blockers')->nullable();
            $table->json('deletion_evidence')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_deletion_requests');
        Schema::dropIfExists('retention_policies');
        Schema::dropIfExists('usage_events');
        Schema::dropIfExists('usage_reservations');
        Schema::dropIfExists('usage_limits');
        Schema::table('generation_artifacts', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        Schema::table('document_artifacts', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        Schema::table('artifact_versions', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        Schema::table('source_versions', fn (Blueprint $table) => $table->dropColumn('expires_at'));
    }
};
