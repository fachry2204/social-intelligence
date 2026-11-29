<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_articles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('url_hash', 64);
            $t->text('url');
            $t->text('title');
            $t->string('publisher', 190)->nullable();
            $t->string('publisher_domain', 190)->nullable();
            $t->string('provider', 50);
            $t->string('query', 200)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->dateTime('collected_at');
            $t->timestamps();
            $t->unique(['user_id', 'url_hash']);
            $t->index(['user_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_articles');
    }
};
