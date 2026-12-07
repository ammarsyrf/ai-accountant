<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->string('external_message_id', 255);
            $table->string('thread_id', 255)->nullable();
            $table->string('sender', 255)->nullable();
            $table->string('subject', 500)->nullable();
            $table->timestamp('received_at')->nullable()->index();
            $table->text('snippet')->nullable();
            $table->boolean('has_attachments')->default(false);
            $table->json('attachment_metadata')->nullable();
            $table->string('payload_hash', 64)->index();
            $table->string('processing_status', 32)->default('pending')->index();
            $table->timestamps();

            $table->unique(['connected_account_id', 'external_message_id'], 'source_messages_account_external_unique');
        });

        Schema::create('ingestion_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('connected_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->foreignId('source_message_id')->constrained('source_messages')->cascadeOnDelete();
            $table->foreignId('sync_run_id')->nullable()->constrained('sync_runs')->nullOnDelete();
            $table->string('idempotency_key', 128)->unique();
            $table->string('event_type', 64);
            $table->string('status', 32)->default('recorded')->index();
            $table->json('metadata')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['connected_account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingestion_events');
        Schema::dropIfExists('source_messages');
    }
};
