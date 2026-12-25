<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_holdings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('symbol', 32);
            $table->string('name', 160);
            $table->string('asset_class', 32)->default('stock');
            $table->string('platform', 80)->nullable();
            $table->char('currency_code', 3)->default('IDR');
            $table->decimal('units', 20, 6)->default(0);
            $table->decimal('avg_cost', 20, 6)->default(0);
            $table->decimal('realized_gain_loss', 20, 2)->default(0);
            $table->decimal('total_dividends', 20, 2)->default(0);
            $table->decimal('total_fees', 20, 2)->default(0);
            $table->decimal('latest_price', 20, 6)->nullable();
            $table->date('latest_price_date')->nullable();
            $table->string('price_source', 24)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'symbol', 'currency_code']);
        });

        Schema::create('investment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('holding_id')->constrained('investment_holdings')->cascadeOnDelete();
            $table->string('transaction_type', 24);
            $table->date('transaction_date');
            $table->decimal('units', 20, 6)->default(0);
            $table->decimal('unit_price', 20, 6)->default(0);
            $table->decimal('gross_amount', 20, 2);
            $table->decimal('fee_amount', 20, 2)->default(0);
            $table->decimal('realized_gain_loss', 20, 2)->default(0);
            $table->char('currency_code', 3)->default('IDR');
            $table->string('source_reference', 191)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'holding_id', 'transaction_date'], 'inv_tx_owner_holding_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_transactions');
        Schema::dropIfExists('investment_holdings');
    }
};
