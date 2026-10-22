<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_change_proposals', function (Blueprint $table): void {
            $table->foreignId('resolved_by')->nullable()->after('proposed_by')->constrained('users')->nullOnDelete();
            $table->uuid('resolved_requirement_revision_id')->nullable()->after('resolved_by');
            $table->text('resolution_note')->nullable()->after('resolved_requirement_revision_id');
            $table->timestamp('resolved_at')->nullable()->after('resolution_note');
            $table->foreign('resolved_requirement_revision_id')->references('id')->on('requirement_revisions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('document_change_proposals', function (Blueprint $table): void {
            $table->dropForeign(['resolved_requirement_revision_id']);
            $table->dropForeign(['resolved_by']);
            $table->dropColumn(['resolved_by', 'resolved_requirement_revision_id', 'resolution_note', 'resolved_at']);
        });
    }
};
