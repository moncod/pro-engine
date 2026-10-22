<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_attempts', function (Blueprint $table): void {
            $table->string('codex_thread_id', 100)->nullable()->after('model');
        });
    }

    public function down(): void
    {
        Schema::table('generation_attempts', function (Blueprint $table): void {
            $table->dropColumn('codex_thread_id');
        });
    }
};
