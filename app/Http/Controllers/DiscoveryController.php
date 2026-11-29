<?php

namespace App\Http\Controllers;

use App\Exceptions\PlatformApiException;
use App\Jobs\CollectNewsRange;
use App\Models\CollectionJob;
use App\Models\NewsArticle;
use App\Models\NewsCollection;
use App\Models\User;
use App\Services\HotTopics;
use App\Services\IntelligenceQuery;
use App\Services\NewsPreview;
use App\Services\OnlineNews;
use App\Services\PublicListening;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiscoveryController extends Controller
{
    public function searchSocial(Request $r, IntelligenceQuery $query, PublicListening $sources)
    {
        $data = $r->validate(['q' => 'required|string|max:200', 'platform' => 'nullable|in:instagram,facebook,threads,tiktok,x', 'project' => 'nullable|integer|min:1']);
        $term = trim($data['q']);
        if ($term === '') {
            throw ValidationException::withMessages(['q' => 'Masukkan keyword atau hashtag untuk memulai pencarian.']);
        }
        $project = ! empty($data['project']) ? $query->projects($r->user()->id)->with(['keywords', 'hashtags'])->findOrFail($data['project']) : null;
        $capabilities = $sources->capabilities($r->user()->id);
        $platforms = ! empty($data['platform']) ? [$data['platform']] : ['instagram', 'facebook', 'threads', 'tiktok', 'x'];
        $plan = [];
        $eligible = [];
        foreach ($platforms as $platform) {
            $source = $capabilities[$platform];
            $status = 'blocked';
            if ($project && ! in_array($platform, $project->platforms, true)) {
                $reason = 'Platform tidak dipilih dalam proyek ini.';
            } elseif (! $source['ready']) {
                $reason = $platform === 'instagram' ? 'Akses hashtag publik Instagram belum siap. Koneksi akun saja belum memberikan izin pencarian publik.' : ($platform === 'threads' ? 'Kredensial dan izin pencarian publik Threads belum siap.' : 'Kolektor '.$platform.' belum tersambung ke penyedia data.');
                if (($source['last_probe']['reason'] ?? null) === 'permission_denied') {
                    $reason .= ' Uji API terakhir ditolak Meta (kode '.($source['last_probe']['provider_code'] ?? 'tidak tersedia').').';
                }
            } elseif ($platform === 'instagram' && ! preg_match('/^#[\pL\pN_]+$/u', $term)) {
                $reason = 'API Instagram yang tersedia mencari hashtag. Gunakan #hashtag; keyword bebas seluruh Instagram belum didukung.';
            } elseif (! $project) {
                $reason = 'Pilih proyek publik untuk menyimpan hasil koleksi.';
            } elseif ($project->status !== 'active' || $project->starts_at->isFuture() || ($project->ends_at && $project->ends_at->endOfDay()->isPast())) {
                $reason = 'Proyek dijeda atau berada di luar periode koleksi. Aktifkan proyek dan periksa tanggalnya.';
            } else {
                $terms = $platform === 'instagram' ? $project->hashtags->pluck('value') : $project->keywords->pluck('value')->merge($project->hashtags->pluck('value')->map(fn ($v) => '#'.$v));
                $needle = $platform === 'instagram' ? ltrim($term, '#') : $term;
                if (! $terms->contains(fn ($value) => mb_strtolower($value) === mb_strtolower($needle))) {
                    $reason = 'Tambahkan query ini ke aturan keyword/hashtag proyek agar hasil koleksi sesuai konfigurasi proyek.';
                } else {
                    $eligible[] = $platform;
                    $status = 'ready';
                    $reason = 'Query siap dikoleksi.';
                }
            }
            $plan[$platform] = compact('status', 'reason');
        }
        $ids = [];
        if ($eligible) {
            try {
                $ids = $sources->dispatch($project, $eligible, $term);
                $jobs = CollectionJob::whereIn('id', $ids)->get();
                foreach ($eligible as $platform) {
                    $job = $jobs->firstWhere('platform', $platform);
                    $plan[$platform] = $job && $job->status !== 'failed' ? ['status' => 'queued', 'reason' => 'Query publik diantrikan. Menunggu hasil worker.'] : ['status' => 'failed', 'reason' => 'Query gagal dikirim ke queue. Periksa worker atau antrean.'];
                }
            } catch (ValidationException $e) {
                foreach ($eligible as $platform) {
                    $plan[$platform] = ['status' => 'blocked', 'reason' => collect($e->errors())->flatten()->first()];
                }
            }
        }

        return ['query' => $term, 'platforms' => $plan, 'collection_ids' => $ids, 'project_id' => $project?->id,
            'status' => collect($plan)->contains(fn ($p) => $p['status'] === 'queued') ? 'queued' : 'not_started',
            'message' => collect($plan)->contains(fn ($p) => $p['status'] === 'queued') ? 'Koleksi publik dimulai. Hasil tersimpan diperiksa sambil menunggu worker.' : 'Pencarian sumber publik belum dapat berjalan. Lihat alasan per platform; hasil dataset tersimpan tetap ditampilkan.'];
    }

    public function social(Request $r, IntelligenceQuery $query, PublicListening $sources)
    {
        $filters = $r->validate(['q' => 'nullable|string|max:200', 'platform' => 'nullable|in:instagram,facebook,threads,tiktok,x', 'page' => 'nullable|integer|min:1', 'project' => 'nullable|integer|min:1']);
        $page = $query->posts($r->user()->id, $filters)->with(['analysis', 'project'])->whereIn('source_type', ['public_import', 'public_hashtag', 'public_keyword', 'public_provider'])->latest('published_at')->latest('id')->paginate(15);
        $page->getCollection()->transform(fn ($p) => $query->row($p, 'post'));

        return ['results' => $page, 'sources' => $sources->capabilities($r->user()->id), 'scope' => 'Hasil dari dataset publik yang sudah dikumpulkan atau diimpor. Pencarian ini tidak mengambil semua postingan platform secara langsung.'];
    }

    public function news(Request $r)
    {
        $filters = $r->validate(['q' => 'nullable|string|max:200', 'title_q' => 'nullable|string|max:200', 'publisher' => 'nullable|string|max:190', 'page' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'collection' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:10|max:100', 'project' => 'nullable|integer|min:1']);
        $query = NewsArticle::where('user_id', $r->user()->id);
        $project = null;
        $runs = NewsCollection::where('user_id', $r->user()->id);
        if (! empty($filters['project'])) {
            $project = app(IntelligenceQuery::class)->projects($r->user()->id)->findOrFail($filters['project']);
            $runs->where('monitoring_project_id', $project->id);
        }
        if (! empty($filters['collection'])) {
            $run = $runs->findOrFail($filters['collection']);
            $query->whereIn('id', $run->articles()->select('news_articles.id'));
        } else {
            if (isset($project)) {
                $query->whereIn('id', DB::table('news_collection_articles')->select('news_article_id')->whereIn('news_collection_id', (clone $runs)->select('id')));
            }
            if (! empty($filters['q'])) {
                $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
                $matchedRuns = (clone $runs)->whereRaw("query LIKE ? ESCAPE '!'", [$term]);
                $matchedArticles = DB::table('news_collection_articles')->select('news_article_id')->whereIn('news_collection_id', $matchedRuns->select('id'));
                $query->where(function ($q) use ($term, $matchedArticles, $project) {
                    $q->whereRaw("title LIKE ? ESCAPE '!'", [$term])->orWhereIn('id', $matchedArticles);
                    if (! $project) {
                        $q->orWhereRaw("query LIKE ? ESCAPE '!'", [$term]);
                    }
                });
            }
        }
        if (! empty($filters['publisher'])) {
            $query->where('publisher_domain', $filters['publisher']);
        }
        if (! empty($filters['title_q'])) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['title_q']).'%';
            $query->whereRaw("title LIKE ? ESCAPE '!'", [$term]);
        }
        if (! empty($filters['from'])) {
            $query->where('published_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('published_at', '<=', $filters['to'].' 23:59:59');
        }
        $metrics = ['total_articles' => (clone $query)->count(), 'publishers' => (clone $query)->distinct()->count('publisher_domain'),
            'earliest_publication' => (clone $query)->min('published_at'), 'latest_publication' => (clone $query)->max('published_at'),
            'last_collected_at' => (clone $query)->max('collected_at')];

        return ['results' => $query->latest('published_at')->latest('id')->paginate($filters['per_page'] ?? 25), 'metrics' => $metrics,
            'scope' => 'Seluruh tautan yang berhasil diambil ditampilkan melalui halaman tabel. Koleksi dibagi per rentang tanggal; indeks sumber tetap dapat membatasi hasil dan arsip. Status parsial ditampilkan jika batas sumber tercapai.'];
    }

    public function refreshNews(Request $r, OnlineNews $news)
    {
        $data = $r->validate(['q' => 'nullable|string|max:200', 'from' => 'nullable|required_with:to|date_format:Y-m-d', 'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from']);
        $projectId = $r->validate(['project' => 'nullable|integer|min:1'])['project'] ?? null;
        if ($projectId) {
            $project = app(IntelligenceQuery::class)->projects($r->user()->id)->with('keywords')->findOrFail($projectId);
            $term = trim($data['q'] ?? '');
            $terms = $project->keywords->pluck('value');
            $data['q'] = $term === '' ? $terms->first() : $terms->first(fn ($value) => mb_strtolower($value) === mb_strtolower($term));
            if (! $data['q']) {
                throw ValidationException::withMessages(['q' => 'Pilih keyword yang terdaftar pada proyek.']);
            }
            if (empty($data['from']) || empty($data['to'])) {
                throw ValidationException::withMessages(['from' => 'Tentukan rentang tanggal koleksi proyek.']);
            }
        }
        if (! empty($data['from']) && ! empty($data['to'])) {
            if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > 3660) {
                throw ValidationException::withMessages(['to' => 'Rentang maksimal 10 tahun per koleksi.']);
            }
            $run = DB::transaction(function () use ($r, $data, $projectId) {
                User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
                $active = NewsCollection::where('user_id', $r->user()->id)->where('monitoring_project_id', $projectId)->where('query', trim($data['q'] ?? ''))->whereDate('from_date', $data['from'])->whereDate('to_date', $data['to'])
                    ->whereIn('status', ['queued', 'running'])->latest('id')->first();
                if ($active) {
                    return $active;
                }
                $run = NewsCollection::create(['user_id' => $r->user()->id, 'monitoring_project_id' => $projectId, 'query' => trim($data['q'] ?? ''), 'from_date' => $data['from'], 'to_date' => $data['to'],
                    'status' => 'queued', 'pending_windows' => [['from' => $data['from'], 'to' => $data['to']]]]);

                return $run;
            });

            if ($run->wasRecentlyCreated) {
                try {
                    CollectNewsRange::dispatch($run->id);
                } catch (\Throwable $e) {
                    $run->update(['status' => 'paused', 'errors' => [['reason' => 'queue_unavailable']]]);
                }
            }

            return response()->json(['collection' => $this->collectionData($run), 'message' => 'Koleksi rentang tanggal dimulai. Hasil tidak dibatasi 100 secara total; tunggu proses pembagian rentang selesai.'], 202);
        }
        try {
            return $news->collect($r->user()->id, $data['q'] ?? null);
        } catch (PlatformApiException $e) {
            return response()->json(['message' => 'Sumber berita sedang tidak tersedia. Data tersimpan masih dapat dibaca. Coba perbarui kembali.', 'reason' => $e->reason], 503);
        }
    }

    public function newsArticle(Request $r, int $article, NewsPreview $preview)
    {
        $record = NewsArticle::where('user_id', $r->user()->id)->findOrFail($article);

        return ['article' => $record, 'preview' => $preview->forArticle($record)];
    }

    public function newsHistory(Request $r)
    {
        $project = $r->validate(['project' => 'nullable|integer|min:1'])['project'] ?? null;
        $runs = NewsCollection::where('user_id', $r->user()->id);
        if ($project) {
            app(IntelligenceQuery::class)->projects($r->user()->id)->findOrFail($project);
            $runs->where('monitoring_project_id', $project);
        }

        return $runs->latest('id')->paginate(10)->through(fn ($run) => $this->collectionData($run));
    }

    public function newsCollection(Request $r, int $collection)
    {
        return $this->collectionData(NewsCollection::where('user_id', $r->user()->id)->findOrFail($collection));
    }

    public function resumeNews(Request $r, int $collection)
    {
        $run = DB::transaction(function () use ($r, $collection) {
            $run = NewsCollection::where('user_id', $r->user()->id)->whereKey($collection)->lockForUpdate()->firstOrFail();
            abort_unless($run->status === 'paused' && count($run->pending_windows ?? []) > 0, 422, 'Tidak ada koleksi terhenti yang dapat dilanjutkan.');
            $run->update(['status' => 'queued', 'errors' => [], 'finished_at' => null]);

            return $run;
        });
        try {
            CollectNewsRange::dispatch($run->id);
        } catch (\Throwable $e) {
            $run->update(['status' => 'paused', 'errors' => [['reason' => 'queue_unavailable']]]);
        }

        return $this->collectionData($run);
    }

    private function collectionData(NewsCollection $run): array
    {
        return ['id' => $run->id, 'query' => $run->query, 'from' => $run->from_date->toDateString(), 'to' => $run->to_date->toDateString(), 'status' => $run->status,
            'articles_count' => $run->articles()->count(), 'requests_completed' => $run->requests_completed, 'pending_windows' => count($run->pending_windows ?? []),
            'saturated_days' => $run->saturated_days ?? [], 'unknown_dates' => $run->unknown_dates, 'errors' => $run->errors ?? [],
            'started_at' => $run->started_at?->toIso8601String(), 'finished_at' => $run->finished_at?->toIso8601String(),
            'coverage' => trim($run->query) === ''
                ? 'Tanpa keyword: feed berita utama terbaru disaring sesuai tanggal. Ini bukan seluruh arsip berita pada rentang tersebut. Masukkan keyword untuk pencarian arsip berdasarkan tanggal.'
                : 'Hasil tersedia pada indeks sumber, bukan jaminan seluruh berita. Tanggal yang masih mencapai batas sumber ditandai parsial.'];
    }

    public function hot(Request $r, IntelligenceQuery $query, HotTopics $hot)
    {
        $now = now();
        $posts = $query->posts($r->user()->id, [])->whereIn('source_type', ['public_import', 'public_hashtag', 'public_keyword', 'public_provider'])
            ->where('published_at', '>=', $now->copy()->subHours(48))->where('published_at', '<=', $now)->latest('published_at')->limit(3000)->get()->unique(fn ($p) => $p->platform.':'.$p->external_id);
        $news = NewsArticle::where('user_id', $r->user()->id)->where('published_at', '>=', $now->copy()->subHours(48))->where('published_at', '<=', $now)->latest('published_at')->limit(1000)->get();
        $documents = $posts->map(fn ($p) => ['id' => $p->platform.':'.$p->external_id, 'kind' => 'social', 'source' => $p->platform, 'text' => $p->text ?? '', 'url' => $p->permalink, 'published_at' => $p->published_at]);
        $documents = $documents->concat($news->map(fn ($a) => ['id' => 'news:'.$a->url_hash, 'kind' => 'news', 'source' => $a->publisher_domain ?? $a->publisher ?? 'news',
            'text' => $a->publisher ? preg_replace('/\s+-\s+'.preg_quote($a->publisher, '/').'$/iu', '', $a->title) : $a->title,
            'url' => $a->url, 'published_at' => $a->published_at]));

        return ['topics' => $hot->rank($documents, $now), 'generated_at' => $now->toIso8601String(), 'window_hours' => 24,
            'coverage' => ['social_documents_48h' => $posts->count(), 'news_documents_48h' => $news->count(), 'social_limit' => 3000, 'news_limit' => 1000,
                'latest_news_collection' => NewsArticle::where('user_id', $r->user()->id)->max('collected_at'),
                'method' => 'Frekuensi kata bermakna pada dokumen unik 24 jam terakhir, dibandingkan 24 jam sebelumnya. Minimal 2 dokumen per kata; peringkat menurut volume lalu jumlah sumber. Maksimal 40 kata per dokumen. Ini kandidat topik berbasis kata, bukan pengelompokan isu semantik atau ukuran popularitas seluruh internet.']];
    }
}
