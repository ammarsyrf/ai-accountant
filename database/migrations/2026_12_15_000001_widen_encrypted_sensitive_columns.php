<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_messages', function (Blueprint $table): void {
            $table->text('subject')->nullable()->change();
            $table->longText('snippet')->nullable()->change();
        });

        Schema::table('extraction_results', function (Blueprint $table): void {
            $table->longText('extracted_json')->nullable()->change();
        });

        Schema::table('extraction_items', function (Blueprint $table): void {
            $table->longText('raw_item_json')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally left as a no-op to avoid truncating encrypted ciphertext
        // or failing JSON validation on encrypted payloads.
    }
};
