<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('generation_run_id');
            $table->uuid('baseline_export_artifact_id');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('status', 32)->default('accepted_pending_merge');
            $table->string('storage_key');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('bytes');
            $table->json('manifest');
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->restrictOnDelete();
            $table->foreign('baseline_export_artifact_id')->references('id')->on('generation_artifacts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_imports');
    }
};
