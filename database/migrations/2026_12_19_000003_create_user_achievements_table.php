<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('achievement_key', 64);
            $table->timestamp('unlocked_at');
            $table->timestamp('reward_claimed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'achievement_key']);
            $table->index(['user_id', 'unlocked_at']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_achievements');
    }
};
