<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('alliances', function (Blueprint $table) {
            $table->unsignedTinyInteger('alliance_class')->nullable()->after('newcomer_rank_name');
            $table->boolean('alliance_class_free_used')->default(false)->after('alliance_class');
        });
    }

    public function down(): void
    {
        Schema::table('alliances', function (Blueprint $table) {
            $table->dropColumn(['alliance_class', 'alliance_class_free_used']);
        });
    }
};
