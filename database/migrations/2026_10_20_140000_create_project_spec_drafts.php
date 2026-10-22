<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_spec_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id')->unique();
            $table->uuid('source_version_id')->nullable();
            $table->uuid('ai_extraction_run_id')->nullable();
            $table->text('overview')->nullable();
            $table->json('objectives');
            $table->json('actors');
            $table->json('entities');
            $table->json('workflows');
            $table->json('api_intentions');
            $table->json('stack');
            $table->string('review_status', 32)->default('ai_suggested');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->foreign('source_version_id')->references('id')->on('source_versions')->nullOnDelete();
            $table->foreign('ai_extraction_run_id')->references('id')->on('ai_extraction_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_spec_drafts');
    }
};
