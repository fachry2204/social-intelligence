<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_connections', function (Blueprint $table) {
            $table->string('login_mode', 20)->nullable();
        });
        Schema::table('oauth_tokens', function (Blueprint $table) {
            $table->boolean('is_non_expiring')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('oauth_tokens', fn (Blueprint $table) => $table->dropColumn('is_non_expiring'));
        Schema::table('social_connections', fn (Blueprint $table) => $table->dropColumn('login_mode'));
    }
};
