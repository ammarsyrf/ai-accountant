<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 160);
            $table->string('period_type', 24)->default('monthly');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('amount_limit', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->unsignedTinyInteger('alert_threshold_percent')->default(80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'start_date', 'end_date']);
        });

        Schema::create('financial_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('linked_financial_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->string('name', 160);
            $table->decimal('target_amount', 20, 2);
            $table->decimal('current_amount', 20, 2)->default('0.00');
            $table->char('currency_code', 3)->default('IDR');
            $table->date('target_date')->nullable();
            $table->string('status', 24)->default('active');
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_goals');
        Schema::dropIfExists('budgets');
    }
};
