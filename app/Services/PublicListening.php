<?php

namespace App\Services;

use App\Jobs\CollectPublicConversation;
use App\Models\AuditLog;
use App\Models\CollectionJob;
use App\Models\MonitoringProject;
use App\Models\SocialConnection;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicListening
{
    public function capabilities(int $userId): array
    {
        $result = [];
        $probes = AuditLog::where('user_id', $userId)->where('event', 'public_source.probed')->latest('id')->limit(20)->get();
        foreach (['instagram', 'threads'] as $platform) {
            $connection = $this->connection($userId, $platform);
            $approved = (bool) config('intelligence.public_sources.'.$platform.'_approved');
            $probe = $probes->first(fn ($p) => ($p->metadata['platform'] ?? null) === $platform);
            $result[$platform] = ['ready' => $approved && $connection !== null, 'approval_configured' => $approved,
                'last_probe' => $probe ? ['reason' => $probe->metadata['reason'] ?? null, 'provider_code' => $probe->metadata['provider_code'] ?? null, 'checked_at' => $probe->created_at->toIso8601String()] : null,
                'credential_ready' => $connection !== null, 'method' => $platform === 'instagram' ? 'hashtag' : 'keyword',
                'limitation' => $platform === 'instagram' ? 'Hashtag publik; bukan pencarian keyword global. Memerlukan akses konten publik Meta. Maksimal 30 hashtag unik per kredensial dalam 7 hari.' : 'Pencarian keyword publik memerlukan persetujuan threads_keyword_search. Hasil mengikuti cakupan dan batas Meta.'];
        }
        foreach (['facebook', 'tiktok', 'x'] as $platform) {
            $result[$platform] = ['ready' => false, 'approval_configured' => false, 'credential_ready' => false, 'method' => 'public_dataset',
                'last_probe' => null, 'limitation' => 'Pencarian dataset publik impor tersedia. Kolektor langsung memerlukan koneksi penyedia data untuk platform ini.'];
        }

        return $result;
    }

    public function connection(int $userId, string $platform): ?SocialConnection
    {
        $permission = $platform === 'instagram' ? 'instagram_basic' : 'threads_keyword_search';

        return SocialConnection::where('user_id', $userId)->where('platform', $platform)->where('status', 'connected')->with('token')->get()
            ->first(fn ($c) => $c->token?->isUsable() && in_array($permission, $c->permissions ?? [], true)
                && ($platform !== 'instagram' || $c->login_mode === 'unified'));
    }

    public function dispatch(MonitoringProject $project, ?array $selectedPlatforms = null, ?string $searchQuery = null): array
    {
        $ids = DB::transaction(function () use ($project, $selectedPlatforms, $searchQuery) {
            $project = MonitoringProject::whereKey($project->id)->lockForUpdate()->firstOrFail()->load(['keywords', 'hashtags']);
            if ($project->monitoring_mode !== 'public_listening' || $project->status !== 'active' || $project->starts_at->isFuture()
                || ($project->ends_at && $project->ends_at->endOfDay()->isPast())) {
                throw ValidationException::withMessages(['project' => 'Aktifkan proyek publik dalam periode monitoring sebelum koleksi.']);
            }
            if (CollectionJob::where('monitoring_project_id', $project->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw ValidationException::withMessages(['project' => 'Koleksi proyek masih berlangsung.']);
            }
            $ids = [];
            $capabilities = $this->capabilities($project->user_id);
            foreach ($project->platforms as $platform) {
                if ($selectedPlatforms !== null && ! in_array($platform, $selectedPlatforms, true)) {
                    continue;
                }
                if (! $capabilities[$platform]['ready']) {
                    continue;
                }
                $connection = $this->connection($project->user_id, $platform);
                $queries = $platform === 'instagram' ? $project->hashtags->pluck('value') : $project->keywords->pluck('value')->merge($project->hashtags->pluck('value')->map(fn ($v) => '#'.$v));
                if ($searchQuery !== null) {
                    $needle = $platform === 'instagram' ? ltrim($searchQuery, '#') : $searchQuery;
                    $queries = $queries->filter(fn ($value) => mb_strtolower($value) === mb_strtolower($needle));
                }
                foreach ($queries->unique() as $query) {
                    $job = CollectionJob::create(['monitoring_project_id' => $project->id, 'platform' => $platform, 'status' => 'queued',
                        'coverage' => ['scope' => 'public_query', 'connection_id' => $connection->id, 'query' => $query, 'method' => $capabilities[$platform]['method'],
                            'comments' => 'not_collected', 'full_platform_coverage' => false, 'page_limit' => 3]]);
                    $ids[] = $job->id;
                }
            }
            if (! $ids) {
                throw ValidationException::withMessages(['source' => 'Belum ada sumber publik siap untuk query ini. Periksa kredensial, persetujuan akses publik, dan hashtag/keyword proyek; atau impor CSV dari sumber eksternal.']);
            }
            $project->update(['last_requested_at' => now()]);

            return $ids;
        });
        foreach ($ids as $id) {
            try {
                CollectPublicConversation::dispatch($id);
            } catch (\Throwable $e) {
                CollectionJob::whereKey($id)->update(['status' => 'failed', 'finished_at' => now()]);
            }
        }

        return $ids;
    }

    public function matches(MonitoringProject $project, array $record): bool
    {
        if (! in_array($record['platform'], $project->platforms, true)) {
            return false;
        }
        $date = Carbon::parse($record['published_at']);
        if ($date->lt($project->starts_at->startOfDay()) || ($project->ends_at && $date->gt($project->ends_at->endOfDay()))) {
            return false;
        }
        $text = mb_strtolower($record['text'] ?? '');
        if ($project->exclusions->contains(fn ($e) => str_contains($text, mb_strtolower($e->value)))) {
            return false;
        }
        $checks = $project->keywords->map(fn ($k) => str_contains($text, mb_strtolower($k->value)));
        $tags = array_map(fn ($v) => mb_strtolower(ltrim($v, '#')), $record['hashtags'] ?? []);
        foreach ($project->hashtags as $tag) {
            $checks->push(in_array(mb_strtolower($tag->value), $tags, true));
        }
        if ($project->public_accounts) {
            $checks->push(in_array(mb_strtolower($record['username'] ?? ''), $project->public_accounts, true));
        }

        return $checks->isNotEmpty() && ($project->match_mode === 'all' ? ! $checks->contains(false) : $checks->contains(true));
    }
}
