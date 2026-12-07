<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('accounting_period_id')->constrained('accounting_periods')->restrictOnDelete();
            $table->unsignedBigInteger('transaction_id')->nullable()->index();
            $table->string('entry_number', 40);
            $table->date('entry_date');
            $table->char('currency_code', 3)->default('IDR');
            $table->string('description', 500);
            $table->string('status', 16)->default('draft');
            $table->string('idempotency_key', 128);
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'entry_number']);
            $table->unique(['user_id', 'idempotency_key']);
            $table->unique(['reversal_of_id']);
            $table->index(['user_id', 'entry_date', 'status']);
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('line_number');
            $table->decimal('debit', 20, 2)->default('0.00');
            $table->decimal('credit', 20, 2)->default('0.00');
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->unique(['journal_entry_id', 'line_number']);
            $table->index(['chart_of_account_id', 'journal_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
