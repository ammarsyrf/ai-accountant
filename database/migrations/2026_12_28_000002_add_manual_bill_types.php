<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bills', function (Blueprint $table): void {
            $table->string('bill_type', 20)->default('installment');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('manual_bill_amounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manual_bill_id')->constrained('manual_bills')->cascadeOnDelete();
            $table->unsignedSmallInteger('cycle');
            $table->decimal('amount', 20, 2);
            $table->timestamps();
            $table->unique(['manual_bill_id', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_bill_amounts');
        Schema::table('manual_bills', function (Blueprint $table): void {
            $table->dropColumn(['bill_type', 'is_active']);
        });
    }
};
