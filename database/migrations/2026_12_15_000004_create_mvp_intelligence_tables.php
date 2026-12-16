<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('match_type', 30)->default('merchant');
            $table->string('pattern');
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'priority']);
        });

        Schema::create('recurring_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('merchant_name');
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->decimal('average_amount', 20, 2);
            $table->char('currency', 3)->default('IDR');
            $table->unsignedInteger('interval_days')->default(30);
            $table->date('next_due_date')->nullable();
            $table->string('status', 30)->default('suggested');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('fx_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3)->default('IDR');
            $table->decimal('rate', 20, 6);
            $table->date('rate_date');
            $table->string('source', 40)->default('manual');
            $table->timestamps();

            $table->unique(['base_currency', 'quote_currency', 'rate_date']);
        });

        Schema::create('weekly_recaps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('week_start');
            $table->date('week_end');
            $table->decimal('total_spent', 20, 2);
            $table->decimal('vs_usual_delta', 20, 2)->default(0);
            $table->string('top_merchant')->nullable();
            $table->unsignedInteger('transaction_count')->default(0);
            $table->json('details_json')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_recaps');
        Schema::dropIfExists('fx_rates');
        Schema::dropIfExists('recurring_bills');
        Schema::dropIfExists('user_rules');
    }
};
