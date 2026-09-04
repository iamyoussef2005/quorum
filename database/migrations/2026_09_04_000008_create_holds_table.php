<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->uuid('account_id')->index();
            $table->uuid('escrow_account_id')->index();
            $table->uuid('journal_id')->index(); // Initial hold journal (account -> escrow)
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->index();
            $table->string('status', 20)->default('active')->index(); // active, captured, voided, expired
            $table->uuid('capture_journal_id')->nullable()->index();
            $table->uuid('void_journal_id')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('account_id')->references('id')->on('accounts')->cascadeOnDelete();
            $table->foreign('escrow_account_id')->references('id')->on('accounts')->cascadeOnDelete();
            $table->foreign('journal_id')->references('id')->on('journals')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holds');
    }
};
