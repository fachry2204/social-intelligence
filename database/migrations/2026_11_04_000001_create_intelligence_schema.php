<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('role_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('retention_days')->default(90);
        });
        Schema::create('social_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('platform_user_id');
            $t->string('username');
            $t->string('status', 30)->default('disconnected');
            $t->json('permissions')->nullable();
            $t->timestamp('last_connected_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'platform', 'platform_user_id'], 'social_identity_unique');
        });
        Schema::create('oauth_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_connection_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('access_token');
            $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamp('refreshed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('monitoring_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->json('platforms');
            $t->string('status', 20)->default('paused');
            $t->date('starts_at');
            $t->date('ends_at')->nullable();
            $t->unsignedInteger('collection_interval_minutes')->default(60);
            $t->json('sentiment_config')->nullable();
            $t->boolean('is_demo')->default(false)->index();
            $t->timestamp('last_successful_collection_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        foreach (['monitoring_keywords', 'monitoring_hashtags', 'monitoring_exclusions'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id();
                $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
                $t->string('value', 190);
                $t->timestamps();
                $t->unique(['monitoring_project_id', 'value']);
            });
        }
        Schema::create('social_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('social_connection_id')->nullable()->constrained()->nullOnDelete();
            $t->string('platform', 20);
            $t->string('external_id', 190);
            $t->string('username')->nullable()->index();
            $t->text('text')->nullable();
            $t->json('hashtags')->nullable();
            $t->string('language', 12)->nullable();
            $t->text('permalink')->nullable();
            $t->string('source_type', 30)->default('post');
            $t->string('availability_status', 30)->default('available');
            $t->unsignedBigInteger('engagement')->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamp('collected_at')->nullable();
            $t->boolean('is_demo')->default(false)->index();
            $t->timestamps();
            $t->unique(['monitoring_project_id', 'platform', 'external_id'], 'project_post_unique');
            $t->index(['monitoring_project_id', 'platform', 'published_at'], 'post_filter_index');
        });
        Schema::create('social_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_post_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 190);
            $t->string('username')->nullable()->index();
            $t->text('text')->nullable();
            $t->text('permalink')->nullable();
            $t->string('availability_status', 30)->default('available');
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamp('collected_at')->nullable();
            $t->unsignedBigInteger('engagement')->nullable();
            $t->timestamps();
            $t->unique(['social_post_id', 'external_id']);
        });
        Schema::create('social_replies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_comment_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 190);
            $t->string('username')->nullable();
            $t->text('text')->nullable();
            $t->text('permalink')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('collected_at')->nullable();
            $t->string('availability_status', 30)->default('available');
            $t->timestamps();
            $t->unique(['social_comment_id', 'external_id']);
        });
        Schema::create('ai_model_versions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('version')->unique();
            $t->json('configuration')->nullable();
            $t->timestamps();
        });
        Schema::create('sentiment_analyses', function (Blueprint $t) {
            $t->id();
            $t->morphs('analyzable');
            $t->foreignId('ai_model_version_id')->constrained()->restrictOnDelete();
            $t->string('sentiment', 20)->index();
            $t->decimal('confidence', 5, 4);
            $t->string('emotion', 30)->nullable();
            $t->string('topic', 40)->nullable();
            $t->string('language', 12)->nullable();
            $t->json('keywords')->nullable();
            $t->json('entities')->nullable();
            $t->json('signals')->nullable();
            $t->timestamp('analyzed_at');
            $t->timestamps();
            $t->unique(['analyzable_type', 'analyzable_id', 'ai_model_version_id'], 'analysis_model_unique');
        });
        Schema::create('topic_analyses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sentiment_analysis_id')->constrained()->cascadeOnDelete();
            $t->string('topic', 40);
            $t->decimal('confidence', 5, 4);
            $t->timestamps();
        });
        Schema::create('account_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('username', 190);
            $t->date('measured_on');
            $t->json('metrics');
            $t->timestamps();
            $t->unique(['monitoring_project_id', 'platform', 'username', 'measured_on'], 'account_snapshot_unique');
        });
        Schema::create('engagement_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_post_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('likes')->nullable();
            $t->unsignedBigInteger('comments')->nullable();
            $t->unsignedBigInteger('shares')->nullable();
            $t->unsignedBigInteger('views')->nullable();
            $t->timestamp('measured_at')->index();
            $t->timestamps();
        });
        Schema::create('collection_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('status', 30)->index();
            $t->text('cursor')->nullable();
            $t->unsignedInteger('pages_collected')->default(0);
            $t->unsignedInteger('records_collected')->default(0);
            $t->json('coverage')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
        Schema::create('collection_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collection_job_id')->constrained()->cascadeOnDelete();
            $t->string('level', 20);
            $t->string('code', 80);
            $t->text('message');
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->json('rate_limit')->nullable();
            $t->timestamps();
        });
        foreach (['trending_keywords', 'trending_hashtags'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id();
                $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
                $t->string('value', 190);
                $t->unsignedInteger('volume');
                $t->decimal('baseline', 14, 4)->nullable();
                $t->decimal('anomaly_score', 10, 4)->nullable();
                $t->dateTime('period_start');
                $t->dateTime('period_end');
                $t->timestamps();
                $t->index(['monitoring_project_id', 'period_start']);
            });
        }
        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $t->string('type', 40);
            $t->string('severity', 20);
            $t->string('title');
            $t->text('message');
            $t->json('evidence')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('generated_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('monitoring_project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('status', 30);
            $t->date('period_start');
            $t->date('period_end');
            $t->json('content')->nullable();
            $t->string('file_path')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event', 80)->index();
            $t->json('metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['personal_access_tokens', 'audit_logs', 'generated_reports', 'alerts', 'trending_hashtags', 'trending_keywords', 'collection_logs', 'collection_jobs', 'engagement_metrics', 'account_metrics', 'topic_analyses', 'sentiment_analyses', 'ai_model_versions', 'social_replies', 'social_comments', 'social_posts', 'monitoring_exclusions', 'monitoring_hashtags', 'monitoring_keywords', 'monitoring_projects', 'oauth_tokens', 'social_connections'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('role_id');
            $t->dropColumn('retention_days');
        });
        Schema::dropIfExists('roles');
    }
};
