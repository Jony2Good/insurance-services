<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('saga_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')
                  ->constrained()
                  ->onDelete('cascade');
            $table->uuid('saga_id')->nullable();
            $table->string('saga_event')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saga_payments');
    }
};
