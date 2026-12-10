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
            $table->text('body_encrypted')->nullable()->after('snippet');
        });
    }

    public function down(): void
    {
        Schema::table('source_messages', function (Blueprint $table): void {
            $table->dropColumn('body_encrypted');
        });
    }
};
