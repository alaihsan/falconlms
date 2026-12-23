<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Manual columns in a class's gradebook (e.g. ulangan harian, PTS, PAS, praktik).
     * Graded assignments from Classwork appear automatically alongside these.
     */
    public function up(): void
    {
        Schema::create('grade_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('category')->default('exam');
            $table->unsignedSmallInteger('max_points')->default(100);
            $table->date('graded_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['space_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grade_columns');
    }
};
