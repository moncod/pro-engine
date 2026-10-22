<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 80);
            $table->string('subject_type', 80);
            $table->string('subject_id', 100);
            $table->json('metadata');
            $table->string('request_id', 64)->nullable();
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->index(['workspace_id', 'project_id', 'created_at']);
        });

        Schema::create('operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->foreignId('initiated_by')->constrained('users');
            $table->string('capability', 80);
            $table->uuid('source_version_id')->nullable();
            $table->uuid('specification_snapshot_id')->nullable();
            $table->string('status', 32)->default('queued');
            $table->string('idempotency_key', 200);
            $table->timestamp('cancelled_at')->nullable();
            $table->json('context');
            $table->timestamps();
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('source_version_id')->references('id')->on('source_versions')->restrictOnDelete();
            $table->foreign('specification_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations');
        Schema::dropIfExists('audit_events');
    }
};
