<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('specification_snapshot_id')->nullable();
            $table->foreignId('initiated_by')->constrained('users');
            $table->unsignedInteger('version');
            $table->string('language', 2);
            $table->string('state', 20);
            $table->string('template_version', 20);
            $table->string('status', 24)->default('queued');
            $table->unsignedInteger('current_content_version')->default(1);
            $table->json('manifest')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'language', 'version']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('specification_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
        });

        Schema::create('document_content_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('document_set_id');
            $table->unsignedInteger('version');
            $table->string('origin', 24);
            $table->json('content');
            $table->char('content_hash', 64);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['document_set_id', 'version']);
            $table->foreign('document_set_id')->references('id')->on('document_sets')->cascadeOnDelete();
        });

        Schema::create('document_artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('document_set_id');
            $table->uuid('document_content_version_id');
            $table->string('format', 8);
            $table->string('media_type', 120);
            $table->string('storage_key');
            $table->char('sha256', 64);
            $table->string('status', 24)->default('available');
            $table->timestamps();
            $table->unique(['document_content_version_id', 'format']);
            $table->foreign('document_set_id')->references('id')->on('document_sets')->cascadeOnDelete();
            $table->foreign('document_content_version_id')->references('id')->on('document_content_versions')->restrictOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });

        Schema::create('document_section_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('document_content_version_id');
            $table->string('section_key', 160);
            $table->uuid('requirement_revision_id')->nullable();
            $table->uuid('source_segment_id')->nullable();
            $table->string('code_artifact_id')->nullable();
            $table->string('test_evidence_id')->nullable();
            $table->timestamps();
            $table->foreign('document_content_version_id')->references('id')->on('document_content_versions')->cascadeOnDelete();
            $table->foreign('requirement_revision_id')->references('id')->on('requirement_revisions')->restrictOnDelete();
            $table->foreign('source_segment_id')->references('id')->on('source_segments')->restrictOnDelete();
        });

        Schema::create('document_change_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('document_set_id');
            $table->string('section_key', 160);
            $table->json('requirement_ids');
            $table->text('proposed_text');
            $table->string('status', 24)->default('needs_review');
            $table->foreignId('proposed_by')->constrained('users');
            $table->timestamps();
            $table->foreign('document_set_id')->references('id')->on('document_sets')->cascadeOnDelete();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_change_proposals');
        Schema::dropIfExists('document_section_links');
        Schema::dropIfExists('document_artifacts');
        Schema::dropIfExists('document_content_versions');
        Schema::dropIfExists('document_sets');
    }
};
