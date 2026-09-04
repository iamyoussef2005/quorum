<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('base_currency', 3)->index();
            $table->string('target_currency', 3)->index();
            $table->decimal('rate', 18, 6); // e.g. 1 USD = 0.920000 EUR
            $table->decimal('fee_percentage', 5, 2)->default(0.50); // 0.50% conversion fee
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_updated_at')->useCurrent();
            $table->timestamps();

            $table->unique(['base_currency', 'target_currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
