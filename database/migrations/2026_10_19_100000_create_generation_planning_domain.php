<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('specification_snapshot_id');
            $table->foreignId('initiated_by')->constrained('users');
            $table->string('preset_id', 100);
            $table->string('preset_version', 24);
            $table->string('mode', 32);
            $table->string('status', 24)->default('planned');
            $table->char('manifest_hash', 64);
            $table->json('manifest');
            $table->unsignedInteger('step_budget');
            $table->unsignedInteger('time_budget_seconds');
            $table->unsignedInteger('token_budget');
            $table->unsignedInteger('used_steps')->default(0);
            $table->unsignedInteger('used_seconds')->default(0);
            $table->unsignedInteger('used_tokens')->default(0);
            $table->unsignedInteger('reserved_steps')->default(0);
            $table->unsignedInteger('reserved_seconds')->default(0);
            $table->unsignedInteger('reserved_tokens')->default(0);
            $table->unsignedTinyInteger('repair_limit')->default(2);
            $table->unsignedTinyInteger('repairs_used')->default(0);
            $table->unsignedInteger('export_sequence')->default(0);
            $table->string('idempotency_key', 200)->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->foreign('workspace_id')->references('id')->on('workspaces')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('specification_snapshot_id')->references('id')->on('specification_snapshots')->restrictOnDelete();
        });
        Schema::create('generation_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_run_id');
            $table->string('key', 80);
            $table->string('stage', 40);
            $table->string('status', 24)->default('planned');
            $table->uuid('active_attempt_id')->nullable();
            $table->json('depends_on');
            $table->json('requirement_ids');
            $table->json('input_artifacts');
            $table->json('permitted_paths');
            $table->json('allowed_tools');
            $table->json('expected_outputs');
            $table->json('acceptance_criteria');
            $table->unsignedInteger('step_budget');
            $table->unsignedInteger('time_budget_seconds');
            $table->unsignedInteger('token_budget');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['generation_run_id', 'key']);
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->cascadeOnDelete();
        });
        Schema::create('generation_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_run_id');
            $table->uuid('generation_task_id');
            $table->unsignedInteger('attempt');
            $table->string('status', 24);
            $table->string('provider', 80);
            $table->string('model', 100);
            $table->string('lease_token_hash', 64)->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('steps')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('cost_status', 24)->default('unknown');
            $table->json('redacted_log')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->unique(['generation_task_id', 'attempt']);
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->cascadeOnDelete();
            $table->foreign('generation_task_id')->references('id')->on('generation_tasks')->cascadeOnDelete();
        });
        Schema::create('generation_artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_run_id');
            $table->uuid('generation_task_id');
            $table->uuid('generation_attempt_id');
            $table->string('kind', 40);
            $table->string('storage_key');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('bytes');
            $table->string('status', 24);
            $table->json('evidence')->nullable();
            $table->timestamps();
            $table->unique(['generation_task_id', 'kind', 'sha256']);
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->cascadeOnDelete();
            $table->foreign('generation_task_id')->references('id')->on('generation_tasks')->cascadeOnDelete();
            $table->foreign('generation_attempt_id')->references('id')->on('generation_attempts')->restrictOnDelete();
        });
        Schema::create('generation_dispatches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_run_id');
            $table->uuid('generation_task_id');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('deliveries')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->json('failure')->nullable();
            $table->timestamps();
            $table->unique('generation_task_id');
            $table->index(['status', 'available_at']);
            $table->foreign('generation_run_id')->references('id')->on('generation_runs')->cascadeOnDelete();
            $table->foreign('generation_task_id')->references('id')->on('generation_tasks')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_dispatches');
        Schema::dropIfExists('generation_artifacts');
        Schema::dropIfExists('generation_attempts');
        Schema::dropIfExists('generation_tasks');
        Schema::dropIfExists('generation_runs');
    }
};
