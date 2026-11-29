<?php

namespace App\Http\Controllers;

use App\Http\Requests\IntelligenceFilter;
use App\Jobs\QueueHealthCheck;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\CollectionJob;
use App\Models\GeneratedReport;
use App\Models\SocialConnection;
use App\Services\ConversationMap;
use App\Services\IntelligenceQuery;
use App\Services\MetaPlatform;
use App\Services\PublicListening;
use App\Services\SentimentBreakdown;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class IntelligenceController extends Controller
{
    public function __construct(private IntelligenceQuery $query) {}

    public function projects(Request $r)
    {
        return $this->query->projects($r->user()->id)->with(['keywords', 'hashtags', 'exclusions'])->withCount('posts')->orderBy('name')->get();
    }

    public function dashboard(IntelligenceFilter $r)
    {
        $filters = $r->validated();
        $uid = $r->user()->id;
        $posts = $this->query->posts($uid, $filters)->with(['analysis', 'project'])->get();
        $comments = $this->query->comments($uid, $filters)->with(['analysis', 'post.project'])->get();
        $all = $posts->map(fn ($p) => $this->query->row($p, 'post'))->concat($comments->map(fn ($c) => $this->query->row($c, 'comment')));
        if (($filters['type'] ?? null) === 'post') {
            $all = $all->where('type', 'post');
        }
        if (($filters['type'] ?? null) === 'comment') {
            $all = $all->where('type', 'comment');
        }
        $sentiments = (new SentimentBreakdown)->count($all->map(fn ($m) => $m['analysis']?->sentiment));
        $timeline = $all->filter(fn ($m) => $m['published_at'])->groupBy(fn ($m) => substr($m['published_at'], 0, 10))->sortKeys()->map(fn ($g, $day) => [
            'date' => $day, 'mentions' => $g->count(), 'positive' => $g->filter(fn ($m) => $m['analysis']?->sentiment === 'POSITIVE')->count(),
            'negative' => $g->filter(fn ($m) => $m['analysis']?->sentiment === 'NEGATIVE')->count(),
            'engagement' => $g->whereNotNull('engagement')->count() ? $g->sum('engagement') : null,
        ])->values();
        $tags = $posts->flatMap(fn ($p) => $p->hashtags ?? [])->countBy()->sortDesc()->take(8)->map(fn ($count, $tag) => ['name' => $tag, 'count' => $count])->values();
        $keywords = $all->flatMap(fn ($m) => $m['analysis']?->keywords ?? [])->countBy()->sortDesc()->take(8)->map(fn ($count, $key) => ['name' => $key, 'count' => $count])->values();

        return response()->json([
            'demo' => $this->query->demo(), 'period' => ['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null],
            'totals' => ['mentions' => $all->count(), 'posts' => $all->where('type', 'post')->count(), 'comments' => $all->where('type', 'comment')->count(),
                'engagement' => $all->whereNotNull('engagement')->count() ? $all->sum('engagement') : null, 'engagement_available' => $all->whereNotNull('engagement')->count(),
                'active_projects' => $this->query->projects($uid)->when($filters['project'] ?? null, fn ($q, $id) => $q->whereKey($id))->where('status', 'active')->count()],
            'sentiments' => $sentiments, 'timeline' => $timeline, 'hashtags' => $tags, 'keywords' => $keywords,
            'platforms' => $all->countBy('platform'), 'topics' => $all->countBy(fn ($m) => $m['analysis']?->topic ?? 'Unclassified'),
            'recent' => $all->sortByDesc('published_at')->take(5)->values(),
            'conversation_map' => (new ConversationMap)->build($posts),
            'coverage' => ['source' => $this->query->demo() ? 'Development fixtures' : 'Collected public and authorized datasets',
                'sources' => $posts->countBy('source_type'),
                'limitations' => 'Cakupan mengikuti query, periode, izin API dan dataset impor; bukan seluruh Instagram atau Threads. Akun pemberi kredensial bukan batas pemilik konten publik. Komentar publik belum dikoleksi oleh pencarian publik. AI belum dijalankan; konten tanpa analisis berstatus UNANALYZED.',
                'last_collection' => $posts->max('collected_at')?->toIso8601String()],
        ]);
    }

    public function mentions(IntelligenceFilter $r)
    {
        $filters = $r->validated();
        $type = $filters['type'] ?? 'post';
        $query = $type === 'comment' ? $this->query->comments($r->user()->id, $filters)->with(['analysis', 'post.project']) : $this->query->posts($r->user()->id, $filters)->with(['analysis', 'project']);
        $page = $query->orderByDesc('published_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 12);
        $page->getCollection()->transform(fn ($item) => $this->query->row($item, $type));

        return $page;
    }

    public function detail(Request $r, string $type, int $id)
    {
        abort_unless(in_array($type, ['post', 'comment']), 404);
        $q = $type === 'post' ? $this->query->posts($r->user()->id, [])->with(['project', 'analysis.modelVersion']) : $this->query->comments($r->user()->id, [])->with(['post.project', 'analysis.modelVersion']);
        $item = $q->findOrFail($id);
        $post = $type === 'post' ? $item : $item->post;

        return ['mention' => $this->query->row($item, $type), 'original_post' => $post->text,
            'related_comments' => $post->comments()->with('analysis')->latest('published_at')->limit(10)->get()];
    }

    public function connections(Request $r)
    {
        $platforms = collect(['instagram', 'threads'])->mapWithKeys(fn ($platform) => [$platform => app(MetaPlatform::class)->readiness($platform)]);
        $connections = SocialConnection::where('user_id', $r->user()->id)->with('token')->get()->map(function ($connection) {
            $data = $connection->toArray();
            unset($data['token']);
            $data['expires_at'] = $connection->token?->expires_at?->toIso8601String();
            $data['token_status'] = ! $connection->token ? 'missing' : ($connection->token->isUsable() ? 'valid' : 'expired');
            $data['token_non_expiring'] = $connection->token?->is_non_expiring ?? false;

            return $data;
        });

        return ['connections' => $connections, 'platforms' => $platforms,
            'public_sources' => app(PublicListening::class)->capabilities($r->user()->id),
            'oauth_available' => $platforms->contains(fn ($p) => $p['ready']),
            'can_manage' => $r->user()->role?->name === 'admin',
            'collection_jobs' => CollectionJob::whereIn('monitoring_project_id', $this->query->projects($r->user()->id)->select('id'))->latest()->limit(10)->get(),
            'message' => 'Koneksi akun menyediakan kredensial API. Buat proyek isu di Monitoring Projects untuk koleksi publik atau impor dataset; sinkronisasi akun sendiri tetap tersedia secara terpisah.'];
    }

    public function alerts(Request $r)
    {
        return Alert::whereIn('monitoring_project_id', $this->query->projects($r->user()->id)->select('id'))->latest()->paginate(20);
    }

    public function readAlert(Request $r, int $alert)
    {
        $item = Alert::whereIn('monitoring_project_id', $this->query->projects($r->user()->id)->select('id'))->findOrFail($alert);
        $item->update(['read_at' => now()]);

        return $item;
    }

    public function reports(Request $r)
    {
        return GeneratedReport::where('user_id', $r->user()->id)->whereIn('monitoring_project_id', $this->query->projects($r->user()->id)->select('id'))->latest()->paginate(20);
    }

    public function accounts(IntelligenceFilter $r)
    {
        $posts = $this->query->posts($r->user()->id, $r->validated())->get();
        $comments = $this->query->comments($r->user()->id, $r->validated())->with('post')->get();

        return $posts->map(fn ($p) => ['username' => $p->username, 'platform' => $p->platform, 'type' => 'post', 'engagement' => $p->engagement])
            ->concat($comments->map(fn ($c) => ['username' => $c->username, 'platform' => $c->post->platform, 'type' => 'comment', 'engagement' => $c->engagement]))
            ->filter(fn ($m) => $m['username'])->groupBy(fn ($m) => $m['platform'].'/'.$m['username'])->map(fn ($g) => [
                'username' => $g->first()['username'], 'platform' => $g->first()['platform'], 'posts' => $g->where('type', 'post')->count(),
                'comments' => $g->where('type', 'comment')->count(), 'engagement' => $g->whereNotNull('engagement')->count() ? $g->sum('engagement') : null,
            ])->sortByDesc('posts')->values();
    }

    public function system(Request $r)
    {
        $redis = 'unavailable';
        try {
            Redis::connection()->ping();
            $redis = 'connected';
        } catch (\Throwable $e) {
        }
        $isAdmin = $r->user()->role?->name === 'admin';

        return ['phase' => 1, 'demo' => $this->query->demo(), 'database' => DB::connection()->getDriverName(),
            'redis' => $redis, 'queue' => config('queue.default'), 'worker' => $isAdmin ? Cache::get('queue_health') : null,
            'can_check_queue' => $isAdmin, 'api_integrations' => 'OAuth akun resmi · konfigurasi diperlukan', 'ai_engine' => 'Phase 4'];
    }

    public function queueCheck(Request $r)
    {
        abort_unless($r->user()->role?->name === 'admin', 403);
        try {
            QueueHealthCheck::dispatch();
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Redis tidak tersedia. Jalankan Redis dan queue worker terlebih dahulu.'], 503);
        }
        AuditLog::create(['user_id' => $r->user()->id, 'event' => 'queue.health_dispatched']);

        return response()->json(['message' => 'Pemeriksaan diantrikan. Muat ulang status setelah worker memproses job.'], 202);
    }
}
