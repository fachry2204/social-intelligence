<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_lookups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 253);
            $table->string('type', 8);
            $table->unsignedSmallInteger('dns_status');
            $table->json('records');
            $table->timestamps();
            $table->index(['monitoring_project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_lookups');
    }
};
