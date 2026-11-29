<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('query', 200)->default('');
            $t->date('from_date');
            $t->date('to_date');
            $t->string('status', 20)->default('queued');
            $t->json('pending_windows');
            $t->json('active_window')->nullable();
            $t->json('saturated_days')->nullable();
            $t->json('errors')->nullable();
            $t->unsignedInteger('requests_completed')->default(0);
            $t->unsignedInteger('unknown_dates')->default(0);
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('news_collection_articles', function (Blueprint $t) {
            $t->foreignId('news_collection_id')->constrained()->cascadeOnDelete();
            $t->foreignId('news_article_id')->constrained()->cascadeOnDelete();
            $t->primary(['news_collection_id', 'news_article_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_collection_articles');
        Schema::dropIfExists('news_collections');
    }
};
