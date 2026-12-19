<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('import_export_offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('offer_date', 10); // YYYY-MM-DD (UTC)
            $table->string('tier', 16); // bronze, silver, gold
            $table->unsignedBigInteger('cost_units'); // Metal-equivalent cost
            $table->string('reward_type', 32); // resources, ships, dark_matter
            $table->json('reward_payload');
            $table->string('status', 16)->default('available'); // available, purchased, claimed
            $table->unsignedTinyInteger('rerolls')->default(0);
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'offer_date']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_export_offers');
    }
};
