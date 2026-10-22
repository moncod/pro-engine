<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->string('original_name');
            $table->string('media_type', 100);
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->unique(['id', 'workspace_id', 'project_id']);
        });

        Schema::create('source_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_document_id');
            $table->unsignedInteger('version');
            $table->char('sha256', 64);
            $table->string('storage_key');
            $table->string('status', 32)->default('uploaded');
            $table->timestamps();
            $table->unique(['source_document_id', 'version']);
            $table->foreign(['source_document_id', 'workspace_id', 'project_id'], 'source_versions_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_documents')->cascadeOnDelete();
            $table->unique(['id', 'workspace_id', 'project_id']);
        });

        Schema::create('source_segments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_version_id');
            $table->unsignedInteger('position');
            $table->string('kind', 32);
            $table->text('original_text');
            $table->text('corrected_text')->nullable();
            $table->string('anchor_type', 24);
            $table->json('anchor');
            $table->unsignedInteger('correction_version')->default(0);
            $table->timestamps();
            $table->unique(['source_version_id', 'position']);
            $table->foreign(['source_version_id', 'workspace_id', 'project_id'], 'source_segments_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_versions')->cascadeOnDelete();
            $table->unique(['id', 'workspace_id', 'project_id']);
        });

        Schema::create('requirements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->string('code', 24);
            $table->string('type', 32);
            $table->unsignedInteger('current_revision')->default(1);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['project_id', 'code']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->unique(['id', 'workspace_id', 'project_id']);
        });

        Schema::create('requirement_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('requirement_id');
            $table->unsignedInteger('revision');
            $table->string('origin', 24);
            $table->string('title');
            $table->text('statement');
            $table->json('acceptance_criteria');
            $table->string('status', 24)->default('draft');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['requirement_id', 'revision']);
            $table->foreign(['requirement_id', 'workspace_id', 'project_id'], 'requirement_revisions_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('requirements')->cascadeOnDelete();
        });

        Schema::create('requirement_source_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('requirement_revision_id');
            $table->uuid('source_segment_id');
            $table->text('quoted_text')->nullable();
            $table->timestamps();
            $table->foreign('requirement_revision_id')->references('id')->on('requirement_revisions')->cascadeOnDelete();
            $table->foreign(['source_segment_id', 'workspace_id', 'project_id'], 'requirement_sources_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_segments')->cascadeOnDelete();
            $table->unique(['requirement_revision_id', 'source_segment_id']);
        });

        Schema::create('clarification_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->text('question');
            $table->boolean('required_for_approval')->default(true);
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users');
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->string('kind', 40);
            $table->text('decision');
            $table->text('rationale')->nullable();
            $table->foreignId('decided_by')->constrained('users');
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('specification_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->unsignedInteger('version');
            $table->string('schema_version', 20);
            $table->json('snapshot');
            $table->char('content_hash', 64);
            $table->foreignId('approved_by')->constrained('users');
            $table->timestamp('approved_at');
            $table->timestamps();
            $table->unique(['project_id', 'version']);
            $table->unique(['project_id', 'content_hash']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('artifact_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('specification_snapshot_id');
            $table->string('kind', 40);
            $table->string('status', 24)->default('pending');
            $table->string('storage_key')->nullable();
            $table->timestamps();
            $table->foreign('specification_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artifact_versions');
        Schema::dropIfExists('specification_snapshots');
        Schema::dropIfExists('decisions');
        Schema::dropIfExists('clarification_questions');
        Schema::dropIfExists('requirement_source_links');
        Schema::dropIfExists('requirement_revisions');
        Schema::dropIfExists('requirements');
        Schema::dropIfExists('source_segments');
        Schema::dropIfExists('source_versions');
        Schema::dropIfExists('source_documents');
    }
};
