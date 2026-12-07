<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('asset_type', 32);
            $table->date('acquisition_date');
            $table->decimal('acquisition_cost', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'asset_type', 'is_active']);
        });

        Schema::create('asset_valuations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->date('valuation_date');
            $table->decimal('value', 20, 2);
            $table->char('currency_code', 3)->default('IDR');
            $table->string('valuation_method', 32)->default('manual');
            $table->string('source', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'valuation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_valuations');
        Schema::dropIfExists('assets');
    }
};
