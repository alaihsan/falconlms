<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds Stage 1 H5P.com capabilities:
     * - archive_path & per-content settings on h5p_packages
     * - h5p_user_states for Content Resume (Save Content State)
     * - h5p_attempts & h5p_attempt_answers for Drill-Down & Learner Reports
     */
    public function up(): void
    {
        Schema::table('h5p_packages', function (Blueprint $table) {
            $table->string('archive_path')->nullable()->after('storage_dir');
            $table->json('settings')->nullable()->after('metadata');
        });

        Schema::create('h5p_user_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sub_content_id', 64)->default('0');
            $table->string('data_type', 64)->default('state');
            $table->longText('data')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'user_id', 'sub_content_id', 'data_type'], 'h5p_user_states_unique');
        });

        Schema::create('h5p_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->decimal('raw_score', 8, 2)->default(0);
            $table->decimal('max_score', 8, 2)->default(0);
            $table->decimal('scaled_score', 6, 2)->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'student_id']);
        });

        Schema::create('h5p_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('h5p_attempt_id')->constrained('h5p_attempts')->cascadeOnDelete();
            $table->string('sub_content_id', 120)->nullable();
            $table->string('question', 500)->nullable();
            $table->text('response')->nullable();
            $table->text('correct_pattern')->nullable();
            $table->decimal('raw_score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index('h5p_attempt_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('h5p_attempt_answers');
        Schema::dropIfExists('h5p_attempts');
        Schema::dropIfExists('h5p_user_states');

        Schema::table('h5p_packages', function (Blueprint $table) {
            $table->dropColumn(['archive_path', 'settings']);
        });
    }
};
