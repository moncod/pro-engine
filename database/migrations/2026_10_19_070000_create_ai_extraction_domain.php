<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->unsignedInteger('draft_version')->default(1));
        Schema::create('ai_extraction_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_version_id');
            $table->foreignId('initiated_by')->constrained('users');
            $table->string('provider', 40);
            $table->string('model', 100);
            $table->string('prompt_version', 40);
            $table->string('schema_version', 40);
            $table->string('status', 32)->default('queued');
            $table->string('idempotency_key', 200);
            $table->unsignedInteger('input_token_budget');
            $table->unsignedInteger('output_token_budget');
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('cost_status', 20)->default('unknown');
            $table->json('failure')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->foreign(['source_version_id', 'workspace_id', 'project_id'], 'ai_runs_source_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_versions')->restrictOnDelete();
        });

        Schema::create('source_clause_coverage', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_segment_id');
            $table->uuid('ai_extraction_run_id');
            $table->string('status', 32);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['source_segment_id', 'ai_extraction_run_id']);
            $table->foreign(['source_segment_id', 'workspace_id', 'project_id'], 'coverage_segment_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_segments')->restrictOnDelete();
            $table->foreign('ai_extraction_run_id')->references('id')->on('ai_extraction_runs')->cascadeOnDelete();
        });

        Schema::create('extraction_claim_quarantine', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('ai_extraction_run_id');
            $table->string('reason', 80);
            $table->json('claim');
            $table->timestamps();
            $table->foreign('ai_extraction_run_id')->references('id')->on('ai_extraction_runs')->cascadeOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });

        Schema::create('specification_conflicts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('ai_extraction_run_id');
            $table->string('kind', 40);
            $table->text('description');
            $table->json('source_segment_ids');
            $table->boolean('mandatory')->default(false);
            $table->uuid('decision_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->foreign('ai_extraction_run_id')->references('id')->on('ai_extraction_runs')->cascadeOnDelete();
            $table->foreign('decision_id')->references('id')->on('decisions')->nullOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });

        Schema::table('clarification_questions', function (Blueprint $table): void {
            $table->json('impacted_items')->nullable();
            $table->uuid('ai_extraction_run_id')->nullable();
            $table->foreign('ai_extraction_run_id')->references('id')->on('ai_extraction_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clarification_questions', function (Blueprint $table): void {
            $table->dropForeign(['ai_extraction_run_id']);
            $table->dropColumn(['impacted_items', 'ai_extraction_run_id']);
        });
        Schema::dropIfExists('source_clause_coverage');
        Schema::dropIfExists('extraction_claim_quarantine');
        Schema::dropIfExists('specification_conflicts');
        Schema::dropIfExists('ai_extraction_runs');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('draft_version'));
    }
};
