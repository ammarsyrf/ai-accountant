<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sender_registry', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('kind', 40)->default('bank');
            $table->json('from_patterns');
            $table->json('subject_patterns')->nullable();
            $table->string('parser_class')->nullable();
            $table->unsignedInteger('parser_version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('connected_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('connected_accounts', 'last_history_id')) {
                $table->string('last_history_id')->nullable()->after('last_synced_at');
            }
            if (! Schema::hasColumn('connected_accounts', 'initial_sync_at')) {
                $table->timestamp('initial_sync_at')->nullable()->after('last_history_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('connected_accounts', function (Blueprint $table): void {
            $columns = array_filter([
                Schema::hasColumn('connected_accounts', 'last_history_id') ? 'last_history_id' : null,
                Schema::hasColumn('connected_accounts', 'initial_sync_at') ? 'initial_sync_at' : null,
            ]);
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::dropIfExists('sender_registry');
    }
};
