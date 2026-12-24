<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Deadlines, meetings and exams already have dates of their own; the
     * calendar only stores what has no other home: events and lesson times.
     */
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            // No class: the event is for the whole school.
            $table->foreignId('space_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('location', 100)->nullable();
            $table->boolean('all_day')->default(false);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();

            $table->index(['space_id', 'starts_at']);
        });

        // The weekly lesson times of a class.
        Schema::create('course_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO: 1 = Monday … 7 = Sunday
            $table->string('starts_at', 5); // 07:30
            $table->string('ends_at', 5);
            $table->string('room', 50)->nullable();
            $table->timestamps();

            $table->index(['space_id', 'weekday']);
        });

        Schema::table('items', function (Blueprint $table) {
            // The deadline students were reminded of; a new deadline is reminded again.
            $table->timestamp('reminded_due_at')->nullable();
            $table->index('due_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['due_at']);
            $table->dropColumn('reminded_due_at');
        });
        Schema::dropIfExists('course_schedules');
        Schema::dropIfExists('calendar_events');
    }
};
