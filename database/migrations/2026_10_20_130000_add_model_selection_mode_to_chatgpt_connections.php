<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatgpt_connections', function (Blueprint $table): void {
            $table->string('model_selection_mode', 16)->default('automatic')->after('models');
        });

        // Existing users explicitly selected their current model before automatic mode existed.
        DB::table('chatgpt_connections')->update(['model_selection_mode' => 'manual']);
    }

    public function down(): void
    {
        Schema::table('chatgpt_connections', function (Blueprint $table): void {
            $table->dropColumn('model_selection_mode');
        });
    }
};
