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
        Schema::create('topic_runs', function (Blueprint $table) {
            $table->id();
            $table->enum('algorithm', ['lda', 'bertopic']);
            $table->json('params');
            $table->unsignedInteger('seed');
            $table->unsignedInteger('n_docs')->nullable();
            $table->foreignId('dataset_version_id')->constrained('dataset_versions');
            $table->json('metrics')->nullable();
            $table->enum('status', ['pending', 'running', 'completed', 'failed'])->default('pending');
            $table->boolean('is_active')->default(false);
            $table->string('model_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('topic_runs');
    }
};
