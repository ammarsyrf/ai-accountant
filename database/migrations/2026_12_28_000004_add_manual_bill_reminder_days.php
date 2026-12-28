<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bills', static function (Blueprint $table): void {
            $table->unsignedTinyInteger('reminder_days')->default(14);
        });
    }

    public function down(): void
    {
        Schema::table('manual_bills', static function (Blueprint $table): void {
            $table->dropColumn('reminder_days');
        });
    }
};
