<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table): void {
            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')->references('id')->on('chart_of_accounts')->nullOnDelete();
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();

            $table->dropForeign(['accounting_period_id']);
            $table->foreign('accounting_period_id')->references('id')->on('accounting_periods')->cascadeOnDelete();

            $table->dropForeign(['reversal_of_id']);
            $table->foreign('reversal_of_id')->references('id')->on('journal_entries')->nullOnDelete();

            $table->dropForeign(['transaction_id']);
            $table->foreign('transaction_id')->references('id')->on('transactions')->nullOnDelete();
        });

        Schema::table('journal_lines', function (Blueprint $table): void {
            $table->dropForeign(['journal_entry_id']);
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->cascadeOnDelete();

            $table->dropForeign(['chart_of_account_id']);
            $table->foreign('chart_of_account_id')->references('id')->on('chart_of_accounts')->cascadeOnDelete();
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')->references('id')->on('categories')->nullOnDelete();
        });

        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropForeign(['chart_of_account_id']);
            $table->foreign('chart_of_account_id')->references('id')->on('chart_of_accounts')->cascadeOnDelete();
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();

            $table->dropForeign(['financial_account_id']);
            $table->foreign('financial_account_id')->references('id')->on('financial_accounts')->nullOnDelete();

            $table->dropForeign(['destination_financial_account_id']);
            $table->foreign('destination_financial_account_id')->references('id')->on('financial_accounts')->nullOnDelete();
        });

        Schema::table('assets', function (Blueprint $table): void {
            $table->dropForeign(['chart_of_account_id']);
            $table->foreign('chart_of_account_id')->references('id')->on('chart_of_accounts')->cascadeOnDelete();
        });

        Schema::table('liabilities', function (Blueprint $table): void {
            $table->dropForeign(['chart_of_account_id']);
            $table->foreign('chart_of_account_id')->references('id')->on('chart_of_accounts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Intentionally left as a no-op to avoid re-introducing restrictOnDelete
        // constraints that block user hard-deletion.
    }
};
