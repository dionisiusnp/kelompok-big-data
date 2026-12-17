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
        Schema::table('reviews_raw', function (Blueprint $table) {
            $table->string('review_id')->nullable()->unique()->after('avatar_url');
            $table->string('date_text')->nullable()->after('review_id');
            $table->unsignedInteger('duration_value')->nullable()->after('date_text');
            $table->enum('duration_unit', ['day', 'week', 'month', 'year'])->nullable()->after('duration_value');
            $table->date('estimated_date')->nullable()->after('duration_unit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews_raw', function (Blueprint $table) {
            $table->dropColumn(['review_id', 'date_text', 'duration_value', 'duration_unit', 'estimated_date']);
        });
    }
};
