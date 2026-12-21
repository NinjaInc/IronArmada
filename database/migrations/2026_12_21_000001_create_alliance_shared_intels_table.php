<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('alliance_shared_intels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alliance_id');
            $table->unsignedBigInteger('espionage_report_id');
            $table->unsignedInteger('shared_by_user_id');
            $table->string('note', 160)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['alliance_id', 'espionage_report_id'], 'alliance_shared_intels_unique');
            $table->index(['alliance_id', 'expires_at'], 'alliance_shared_intels_active_idx');

            $table->foreign('alliance_id')->references('id')->on('alliances')->onDelete('cascade');
            $table->foreign('espionage_report_id')->references('id')->on('espionage_reports')->onDelete('cascade');
            $table->foreign('shared_by_user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alliance_shared_intels');
    }
};
