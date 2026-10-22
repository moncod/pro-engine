<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_version_id');
            $table->string('parser', 80);
            $table->string('parser_version', 40);
            $table->string('status', 32)->default('queued');
            $table->string('idempotency_key', 200);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->unique(['source_version_id', 'idempotency_key']);
            $table->foreign(['source_version_id', 'workspace_id', 'project_id'], 'extraction_runs_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_versions')->cascadeOnDelete();
        });

        Schema::create('specification_traceability_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('specification_snapshot_id');
            $table->uuid('requirement_revision_id');
            $table->uuid('source_segment_id')->nullable();
            $table->timestamps();
            $table->unique(['specification_snapshot_id', 'requirement_revision_id', 'source_segment_id'], 'snapshot_traceability_unique');
            $table->foreign('specification_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
            $table->foreign('requirement_revision_id')->references('id')->on('requirement_revisions')->restrictOnDelete();
            $table->foreign('source_segment_id')->references('id')->on('source_segments')->restrictOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('specification_traceability_links');
        Schema::dropIfExists('extraction_runs');
    }
};
