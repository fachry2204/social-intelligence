<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_collections', function (Blueprint $table) {
            $table->foreignId('monitoring_project_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('news_collections', fn (Blueprint $table) => $table->dropConstrainedForeignId('monitoring_project_id'));
    }
};
