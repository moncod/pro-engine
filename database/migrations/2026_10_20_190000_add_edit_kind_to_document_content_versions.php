<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_content_versions', function (Blueprint $table): void {
            $table->string('edit_kind', 32)->nullable()->after('origin');
        });
    }

    public function down(): void
    {
        Schema::table('document_content_versions', function (Blueprint $table): void {
            $table->dropColumn('edit_kind');
        });
    }
};
