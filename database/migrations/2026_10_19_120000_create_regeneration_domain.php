<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_artifacts', function (Blueprint $table): void {
            $table->string('freshness', 16)->default('current');
            $table->json('stale_reason')->nullable();
        });
        Schema::table('document_artifacts', function (Blueprint $table): void {
            $table->string('freshness', 16)->default('current');
            $table->json('stale_reason')->nullable();
        });
        Schema::create('impact_analyses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_snapshot_id');
            $table->uuid('target_snapshot_id');
            $table->foreignId('created_by')->constrained('users');
            $table->char('analysis_hash', 64);
            $table->json('analysis');
            $table->timestamps();
            $table->unique(['source_snapshot_id', 'target_snapshot_id']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('source_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
            $table->foreign('target_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
        });
        Schema::create('regeneration_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_snapshot_id');
            $table->uuid('target_snapshot_id');
            $table->uuid('baseline_export_artifact_id');
            $table->uuid('generation_import_id');
            $table->uuid('candidate_artifact_id');
            $table->uuid('merged_artifact_id')->nullable();
            $table->foreignId('initiated_by')->constrained('users');
            $table->string('status', 32)->default('reviewing');
            $table->char('base_hash', 64);
            $table->char('current_hash', 64);
            $table->char('candidate_hash', 64);
            $table->char('comparison_hash', 64);
            $table->char('merged_hash', 64)->nullable();
            $table->json('manifest');
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('source_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
            $table->foreign('target_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
            $table->foreign('baseline_export_artifact_id')->references('id')->on('generation_artifacts')->restrictOnDelete();
            $table->foreign('generation_import_id')->references('id')->on('generation_imports')->restrictOnDelete();
            $table->foreign('candidate_artifact_id')->references('id')->on('generation_artifacts')->restrictOnDelete();
            $table->foreign('merged_artifact_id')->references('id')->on('generation_artifacts')->restrictOnDelete();
        });
        Schema::create('regeneration_conflicts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('regeneration_run_id');
            $table->string('path', 500);
            $table->string('kind', 40);
            $table->char('base_sha256', 64)->nullable();
            $table->char('current_sha256', 64)->nullable();
            $table->char('candidate_sha256', 64)->nullable();
            $table->string('status', 24)->default('unresolved');
            $table->string('resolution', 24)->nullable();
            $table->text('resolved_content')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['regeneration_run_id', 'path']);
            $table->foreign('regeneration_run_id')->references('id')->on('regeneration_runs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regeneration_conflicts');
        Schema::dropIfExists('regeneration_runs');
        Schema::dropIfExists('impact_analyses');
        Schema::table('document_artifacts', fn (Blueprint $table) => $table->dropColumn(['freshness', 'stale_reason']));
        Schema::table('generation_artifacts', fn (Blueprint $table) => $table->dropColumn(['freshness', 'stale_reason']));
    }
};
