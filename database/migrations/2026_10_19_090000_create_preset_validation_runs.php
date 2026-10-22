<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preset_validation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('initiated_by')->constrained('users')->restrictOnDelete();
            $table->string('preset_id', 100);
            $table->string('preset_version', 24);
            $table->string('fixture', 100);
            $table->string('status', 24);
            $table->unsignedBigInteger('budget_bytes');
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->unsignedInteger('file_count')->default(0);
            $table->char('tree_hash', 64)->nullable();
            $table->json('event_log');
            $table->json('failure')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preset_validation_runs');
    }
};
