<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('destination_financial_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('linked_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->string('transaction_type', 32);
            $table->date('transaction_date');
            $table->string('description', 500);
            $table->decimal('amount', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->decimal('exchange_rate', 18, 8)->nullable();
            $table->decimal('base_amount', 20, 2)->nullable();
            $table->string('status', 24)->default('confirmed');
            $table->string('external_reference', 128)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'transaction_date']);
            $table->index(['user_id', 'status']);
            $table->index(['financial_account_id', 'transaction_date']);
        });

        Schema::create('transaction_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->string('evidence_type', 40)->default('primary');
            $table->timestamp('linked_at')->useCurrent();
            $table->timestamps();

            $table->unique(['transaction_id', 'source_type', 'source_id'], 'txn_sources_unique_identity');
            $table->index(['source_type', 'source_id']);
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropForeign(['transaction_id']);
        });

        Schema::dropIfExists('transaction_sources');
        Schema::dropIfExists('transactions');
    }
};
