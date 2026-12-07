<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('source_messages')->nullOnDelete();
            $table->string('original_filename', 255);
            $table->string('storage_disk', 64)->default('documents');
            $table->string('storage_path', 500);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('file_size');
            $table->string('checksum_sha256', 64);
            $table->string('document_type', 32)->default('other')->index();
            $table->string('status', 32)->default('uploaded')->index();
            $table->longText('extracted_text')->nullable();
            $table->json('extraction_metadata')->nullable();
            $table->string('extraction_error', 1000)->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('retention_until')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'checksum_sha256']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
