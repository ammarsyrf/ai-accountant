<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connected_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('status', 24)->default('queued');
            $table->unsignedInteger('items_scanned')->default(0);
            $table->unsignedInteger('items_processed')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->timestamps();

            $table->index(['connected_account_id', 'created_at']);
        });

        Schema::create('sync_cursors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connected_account_id')->constrained('connected_accounts')->cascadeOnDelete();
            $table->string('cursor_key', 64);
            $table->text('cursor_value')->nullable();
            $table->timestamps();

            $table->unique(['connected_account_id', 'cursor_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_cursors');
        Schema::dropIfExists('sync_runs');
    }
};
