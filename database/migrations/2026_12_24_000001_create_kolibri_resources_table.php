<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Content that opens in Kolibri. The address of the server is not stored
     * here, so items keep working when the server moves.
     */
    public function up(): void
    {
        Schema::create('kolibri_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('node_id', 32);
            $table->char('content_id', 32)->nullable();
            $table->char('channel_id', 32);
            $table->string('channel_name');
            $table->string('kind', 30);
            $table->unsignedInteger('duration')->nullable();
            $table->string('thumbnail', 50)->nullable();
            $table->string('license')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kolibri_resources');
    }
};
