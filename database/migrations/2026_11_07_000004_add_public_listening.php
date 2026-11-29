<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_projects', function (Blueprint $t) {
            $t->string('monitoring_mode', 30)->default('owned_account');
            $t->json('public_accounts')->nullable();
            $t->string('match_mode', 10)->default('any');
            $t->boolean('auto_collect')->default(false);
            $t->timestamp('last_requested_at')->nullable();
        });
        Schema::table('social_posts', fn (Blueprint $t) => $t->json('provenance')->nullable());
        Schema::create('public_hashtag_queries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_connection_id')->constrained()->cascadeOnDelete();
            $t->string('hashtag', 190);
            $t->timestamp('queried_at')->index();
            $t->index(['social_connection_id', 'queried_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_hashtag_queries');
        Schema::table('social_posts', fn (Blueprint $t) => $t->dropColumn('provenance'));
        Schema::table('monitoring_projects', fn (Blueprint $t) => $t->dropColumn(['monitoring_mode', 'public_accounts', 'match_mode', 'auto_collect', 'last_requested_at']));
    }
};
