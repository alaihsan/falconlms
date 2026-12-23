<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('h5p_live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained('spaces')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('mode', 32); // poll | word_cloud | emoji | chase
            $table->string('status', 24)->default('lobby'); // lobby | active | ended
            $table->unsignedInteger('current_step')->default(0);
            $table->json('config');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['space_id', 'status']);
        });

        Schema::create('h5p_live_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('h5p_live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('step_index')->default(0);
            $table->string('answer', 200);
            $table->boolean('is_correct')->nullable();
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('response_ms')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'user_id', 'step_index']);
            $table->index(['session_id', 'step_index']);
        });

        Schema::create('h5p_live_confusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('h5p_live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['session_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('h5p_live_confusions');
        Schema::dropIfExists('h5p_live_responses');
        Schema::dropIfExists('h5p_live_sessions');
    }
};
