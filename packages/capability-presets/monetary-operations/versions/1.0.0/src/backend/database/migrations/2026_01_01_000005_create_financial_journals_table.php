<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_journals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('business_date');
            $table->char('currency', 3);
            $table->string('status', 16);
            $table->uuid('maker_id');
            $table->uuid('checker_id')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->uuid('reversal_of_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['business_date', 'status']);
        });
        Schema::create('financial_journal_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('journal_id');
            $table->unsignedSmallInteger('line_number');
            $table->string('account_code', 40);
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->timestamps();
            $table->unique(['journal_id', 'line_number']);
        });
        Schema::create('financial_closures', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('closed_through')->unique();
            $table->timestamps();
        });
        Schema::table('financial_journals', function (Blueprint $table): void {
            $table->foreign('reversal_of_id')->references('id')->on('financial_journals')->restrictOnDelete();
        });
        Schema::table('financial_journal_lines', function (Blueprint $table): void {
            $table->foreign('journal_id')->references('id')->on('financial_journals')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE financial_journals ADD CONSTRAINT financial_journals_status_check CHECK (status IN ('draft', 'posted'))");
        DB::statement("ALTER TABLE financial_journals ADD CONSTRAINT financial_journals_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE financial_journals ADD CONSTRAINT financial_journals_checker_check CHECK ((status = \'draft\' AND checker_id IS NULL AND posted_at IS NULL) OR (status = \'posted\' AND checker_id IS NOT NULL AND posted_at IS NOT NULL AND checker_id <> maker_id))');
        DB::statement('ALTER TABLE financial_journal_lines ADD CONSTRAINT financial_journal_lines_sides_check CHECK (debit >= 0 AND credit >= 0 AND ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_closures');
        Schema::dropIfExists('financial_journal_lines');
        Schema::dropIfExists('financial_journals');
    }
};
