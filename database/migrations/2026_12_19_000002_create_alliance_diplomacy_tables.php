<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('alliance_relations', function (Blueprint $table) {
            $table->id();
            $table->string('pair_key', 32)->unique();
            $table->unsignedBigInteger('initiator_alliance_id');
            $table->unsignedBigInteger('target_alliance_id');
            $table->string('type', 16); // allied, nap, war
            $table->string('status', 16)->default('pending'); // pending, active
            $table->string('note', 255)->nullable();
            $table->unsignedInteger('declared_by_user_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();

            $table->index(['initiator_alliance_id', 'status']);
            $table->index(['target_alliance_id', 'status']);
            $table->foreign('initiator_alliance_id')->references('id')->on('alliances')->onDelete('cascade');
            $table->foreign('target_alliance_id')->references('id')->on('alliances')->onDelete('cascade');
            $table->foreign('declared_by_user_id')->references('id')->on('users')->onDelete('set null');
        });

        Schema::create('alliance_wars', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attacker_alliance_id');
            $table->unsignedBigInteger('defender_alliance_id');
            $table->unsignedInteger('declared_by_user_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('status', 16)->default('active'); // active, ended
            $table->unsignedBigInteger('attacker_destruction')->default(0);
            $table->unsignedBigInteger('defender_destruction')->default(0);
            $table->unsignedBigInteger('attacker_loot')->default(0);
            $table->unsignedBigInteger('defender_loot')->default(0);
            $table->unsignedInteger('battles_count')->default(0);
            $table->unsignedBigInteger('peace_proposed_by_alliance_id')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 32)->nullable();
            $table->unsignedBigInteger('winner_alliance_id')->nullable();
            $table->timestamps();

            $table->index(['status', 'started_at']);
            $table->index(['attacker_alliance_id', 'status']);
            $table->index(['defender_alliance_id', 'status']);
            $table->foreign('attacker_alliance_id')->references('id')->on('alliances')->onDelete('cascade');
            $table->foreign('defender_alliance_id')->references('id')->on('alliances')->onDelete('cascade');
            $table->foreign('declared_by_user_id')->references('id')->on('users')->onDelete('set null');
            $table->foreign('winner_alliance_id')->references('id')->on('alliances')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alliance_wars');
        Schema::dropIfExists('alliance_relations');
    }
};
