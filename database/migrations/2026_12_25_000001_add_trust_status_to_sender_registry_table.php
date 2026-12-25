<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sender_registry', function (Blueprint $table): void {
            if (! Schema::hasColumn('sender_registry', 'trust_status')) {
                $table->string('trust_status', 24)->default('discovered')->after('is_active')->index();
            }
            if (! Schema::hasColumn('sender_registry', 'trust_verified_at')) {
                $table->timestamp('trust_verified_at')->nullable()->after('trust_status');
            }
            if (! Schema::hasColumn('sender_registry', 'trust_verified_by')) {
                $table->foreignId('trust_verified_by')->nullable()->after('trust_verified_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('sender_registry', 'trust_notes')) {
                $table->string('trust_notes', 500)->nullable()->after('trust_verified_by');
            }
        });

        // Only promote the 9 curated seeded provider groups to 'trusted'.
        // Any previously discovered or inactive records remain 'discovered' for explicit review.
        DB::table('sender_registry')
            ->where('trust_status', 'discovered')
            ->where('is_active', true)
            ->whereIn('slug', [
                'ocbc',
                'gopay',
                'gojek',
                'bca',
                'jago',
                'major-banks-id',
                'ewallets-id',
                'marketplaces-id',
                'payment-gateways',
            ])
            ->update(['trust_status' => 'trusted']);
    }

    public function down(): void
    {
        Schema::table('sender_registry', function (Blueprint $table): void {
            if (Schema::hasColumn('sender_registry', 'trust_verified_by')) {
                $table->dropConstrainedForeignId('trust_verified_by');
            }

            $columns = array_filter([
                Schema::hasColumn('sender_registry', 'trust_notes') ? 'trust_notes' : null,
                Schema::hasColumn('sender_registry', 'trust_verified_at') ? 'trust_verified_at' : null,
                Schema::hasColumn('sender_registry', 'trust_status') ? 'trust_status' : null,
            ]);

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
