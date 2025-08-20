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
        Schema::create('calcs', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->uuid('number')->nullable(); 
            $table->json('policy')->nullable(); 
            $table->integer('price')->default(0);
            $table->integer('status')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('calcs');
    }
};
