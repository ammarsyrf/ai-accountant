<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_key');
            $table->string('name', 160);
            $table->decimal('amount', 20, 2);
            $table->date('first_due_date');
            $table->unsignedSmallInteger('installments');
            $table->timestamps();
            $table->unique(['user_id', 'request_key']);
        });

        Schema::create('manual_bill_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manual_bill_id')->constrained('manual_bills')->cascadeOnDelete();
            $table->unsignedSmallInteger('cycle');
            $table->timestamps();
            $table->unique(['manual_bill_id', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_bill_payments');
        Schema::dropIfExists('manual_bills');
    }
};
