<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->softDeletes()->index());
        Schema::table('document_sets', fn (Blueprint $table) => $table->softDeletes()->index());
    }

    public function down(): void
    {
        Schema::table('document_sets', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('projects', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
