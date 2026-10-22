<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monetary_examples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('currency', 3);
            $table->decimal('amount', 20, 2);
            $table->timestampsTz();
            $table->index(['currency', 'created_at']);
        });
        DB::statement("ALTER TABLE monetary_examples ADD CONSTRAINT monetary_examples_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('monetary_examples');
    }
};
