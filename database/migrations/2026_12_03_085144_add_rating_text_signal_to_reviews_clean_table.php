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
        Schema::table('reviews_clean', function (Blueprint $table) {
            $table->enum('rating_text_signal', ['consistent', 'short_text', 'empty_text', 'not_applicable'])
                ->default('consistent')
                ->after('quality_flag');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews_clean', function (Blueprint $table) {
            $table->dropColumn('rating_text_signal');
        });
    }
};
