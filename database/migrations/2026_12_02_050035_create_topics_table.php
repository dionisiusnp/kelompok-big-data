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
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('topic_runs')->cascadeOnDelete();
            $table->integer('topic_no');
            $table->string('label', 80)->nullable();
            $table->enum('label_source', ['auto', 'manual'])->default('auto');
            $table->json('keywords');
            $table->decimal('share_pct', 5, 2);
            $table->decimal('complaint_pct', 5, 2)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('topics');
    }
};
