<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_previews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('generation_run_id');
            $table->uuid('generation_artifact_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 24);
            $table->text('url')->nullable();
            $table->text('access_token')->nullable();
            $table->char('source_sha256', 64);
            $table->timestamp('expires_at');
            $table->timestamp('stopped_at')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->index(['generation_run_id', 'status']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->cascadeOnDelete();
            $table->foreign('generation_artifact_id')->references('id')->on('generation_artifacts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_previews');
    }
};
