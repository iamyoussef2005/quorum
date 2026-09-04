<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->nullableMorphs('holder');
            $table->string('account_number', 64)->unique();
            $table->string('name');
            $table->string('currency', 3)->index();
            $table->string('type', 20)->index(); // asset, liability, equity, revenue, expense
            $table->string('status', 20)->default('active')->index(); // active, frozen, closed
            $table->bigInteger('cached_balance')->default(0);
            $table->boolean('allow_overdraft')->default(false);
            $table->bigInteger('overdraft_limit')->default(0);
            $table->unsignedBigInteger('version')->default(1); // For optimistic concurrency checks if needed
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
            $table->index(['tenant_id', 'currency', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
