<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('source_messages')->nullOnDelete();
            $table->string('provider', 64);
            $table->string('model', 128);
            $table->string('prompt_version', 32)->default('v1');
            $table->string('schema_version', 32)->default('1.0');
            $table->json('extracted_json')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('validation_status', 32)->default('pending')->index();
            $table->json('validation_errors')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'validation_status']);
        });

        Schema::create('extraction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extraction_result_id')->constrained('extraction_results')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('transaction_type', 32);
            $table->string('merchant', 255)->nullable();
            $table->date('transaction_date')->nullable();
            $table->decimal('amount', 20, 2)->nullable();
            $table->string('currency', 3)->default('IDR');
            $table->string('description', 500)->nullable();
            $table->string('payment_status', 32)->nullable();
            $table->string('payment_method', 64)->nullable();
            $table->string('reference', 255)->nullable();
            $table->decimal('tax_amount', 20, 2)->nullable();
            $table->decimal('fee_amount', 20, 2)->nullable();
            $table->string('suggested_category', 128)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('validation_status', 32)->default('valid');
            $table->json('raw_item_json')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'transaction_date']);
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('model', 128);
            $table->string('feature', 64);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->string('status', 32);
            $table->string('error_code', 64)->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('extraction_items');
        Schema::dropIfExists('extraction_results');
    }
};
