<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('reference_id', 64)->unique();
            $table->string('idempotency_key', 128)->nullable()->index();
            $table->string('type', 32)->index(); // deposit, withdrawal, transfer, etc.
            $table->string('status', 32)->default('committed')->index(); // pending, committed, reversed, failed
            $table->string('currency', 3)->index();
            $table->bigInteger('amount'); // Transaction total
            $table->string('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journals');
    }
};
