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
        Schema::create('reviews_clean', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_id')->unique()->constrained('reviews_raw')->cascadeOnDelete();
            $table->longText('text_clean')->nullable();
            $table->longText('text_light')->nullable();
            $table->integer('rating')->nullable();
            $table->boolean('is_reply_removed')->default(false);
            $table->enum('quality_flag', ['ok', 'too_short', 'empty_after_clean', 'duplicate', 'reply'])->default('ok');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reviews_clean');
    }
};
