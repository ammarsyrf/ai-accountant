<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('liability_type', 32);
            $table->decimal('original_amount', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->date('start_date');
            $table->date('due_date')->nullable();
            $table->string('status', 24)->default('active');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'liability_type', 'status']);
        });

        Schema::create('liability_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('liability_id')->constrained('liabilities')->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->decimal('outstanding_amount', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->string('source', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['liability_id', 'snapshot_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liability_snapshots');
        Schema::dropIfExists('liabilities');
    }
};
