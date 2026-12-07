<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $table->string('filename', 255)->nullable();
            $table->string('storage_disk', 64)->default('documents');
            $table->string('storage_path', 500)->nullable();
            $table->string('checksum', 64)->nullable()->index();
            $table->string('status', 32)->default('created')->index();
            $table->json('headers_json')->nullable();
            $table->json('mapping_json')->nullable();
            $table->json('totals')->nullable();
            $table->decimal('opening_balance_amount', 20, 2)->nullable();
            $table->date('opening_balance_date')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw_data');
            $table->json('normalized_data')->nullable();
            $table->json('validation_errors')->nullable();
            $table->string('duplicate_key', 128)->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['import_batch_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
    }
};
