<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_versions', function (Blueprint $table): void {
            $table->unsignedBigInteger('byte_size')->default(0)->after('sha256');
        });
        Schema::table('source_segments', function (Blueprint $table): void {
            $table->uuid('extraction_run_id')->nullable()->after('source_version_id');
            $table->json('structured_data')->nullable()->after('anchor');
            $table->boolean('layout_ambiguous')->default(false)->after('structured_data');
            $table->foreign('extraction_run_id')->references('id')->on('extraction_runs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('source_segments', function (Blueprint $table): void {
            $table->dropForeign(['extraction_run_id']);
            $table->dropColumn(['extraction_run_id', 'structured_data', 'layout_ambiguous']);
        });
        Schema::table('source_versions', fn (Blueprint $table) => $table->dropColumn('byte_size'));
    }
};
