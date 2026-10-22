<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_segment_corrections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('project_id');
            $table->uuid('source_segment_id');
            $table->unsignedInteger('revision');
            $table->text('corrected_text');
            $table->foreignId('corrected_by')->constrained('users');
            $table->timestamps();
            $table->unique(['source_segment_id', 'revision']);
            $table->foreign(['source_segment_id', 'workspace_id', 'project_id'], 'segment_corrections_scope_fk')->references(['id', 'workspace_id', 'project_id'])->on('source_segments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_segment_corrections');
    }
};
