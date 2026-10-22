<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_previews', function (Blueprint $table): void {
            $table->text('credentials')->nullable()->after('access_token');
        });
    }

    public function down(): void
    {
        Schema::table('generation_previews', function (Blueprint $table): void {
            $table->dropColumn('credentials');
        });
    }
};
