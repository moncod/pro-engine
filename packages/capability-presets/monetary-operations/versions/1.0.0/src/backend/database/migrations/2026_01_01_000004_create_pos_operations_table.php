<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('operation_type', 16);
            $table->uuid('related_operation_id')->nullable();
            $table->char('currency', 3);
            $table->decimal('amount', 20, 2);
            $table->timestamps();
            $table->index(['related_operation_id', 'operation_type']);
        });
        Schema::create('pos_idempotency_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('operation_name', 80);
            $table->string('idempotency_key', 128);
            $table->char('request_hash', 64);
            $table->uuid('result_id')->nullable();
            $table->timestamps();
            $table->unique(['operation_name', 'idempotency_key']);
        });
        Schema::table('pos_operations', function (Blueprint $table): void {
            $table->foreign('related_operation_id')->references('id')->on('pos_operations')->restrictOnDelete();
        });
        Schema::table('pos_idempotency_records', function (Blueprint $table): void {
            $table->foreign('result_id')->references('id')->on('pos_operations')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE pos_operations ADD CONSTRAINT pos_operations_type_check CHECK (operation_type IN ('sale', 'payment', 'refund'))");
        DB::statement("ALTER TABLE pos_operations ADD CONSTRAINT pos_operations_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE pos_operations ADD CONSTRAINT pos_operations_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_idempotency_records');
        Schema::dropIfExists('pos_operations');
    }
};
