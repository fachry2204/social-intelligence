<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CollectionJob;
use App\Models\MonitoringProject;
use App\Models\SocialPost;
use App\Services\IntelligenceQuery;
use App\Services\PublicListening;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PublicProjectController extends Controller
{
    public function sources(Request $r, PublicListening $listening)
    {
        return ['platforms' => $listening->capabilities($r->user()->id), 'import_ready' => true, 'global_instagram_keyword_search' => false];
    }

    public function save(Request $r, ?int $project = null)
    {
        $item = $project ? $this->owned($r, $project) : null;
        abort_if($item && $item->monitoring_mode !== 'public_listening', 422, 'Proyek akun sendiri tidak dapat diubah menjadi proyek publik. Buat proyek baru.');
        $data = $r->validate([
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:2000',
            'platforms' => 'required|array|min:1|max:5', 'platforms.*' => 'required|in:instagram,facebook,threads,tiktok,x|distinct',
            'status' => 'required|in:active,paused', 'starts_at' => 'required|date_format:Y-m-d', 'ends_at' => 'nullable|date_format:Y-m-d|after_or_equal:starts_at',
            'keywords' => 'present|array|max:10', 'keywords.*' => 'required|string|max:190|distinct',
            'hashtags' => 'present|array|max:10', 'hashtags.*' => ['required', 'string', 'max:190', 'regex:/^#?[\pL\pN_]+$/u', 'distinct'],
            'exclusions' => 'present|array|max:20', 'exclusions.*' => 'required|string|max:190|distinct',
            'public_accounts' => 'present|array|max:20', 'public_accounts.*' => ['required', 'string', 'max:100', 'regex:/^@?[a-zA-Z0-9_.]+$/', 'distinct'],
            'match_mode' => 'required|in:any,all', 'auto_collect' => 'required|boolean', 'collection_interval_minutes' => 'required|integer|min:15|max:1440',
        ]);
        foreach (['keywords', 'hashtags', 'exclusions', 'public_accounts'] as $field) {
            $data[$field] = collect($data[$field])->map(fn ($v) => trim($v))->filter()->map(fn ($v) => in_array($field, ['hashtags', 'public_accounts']) ? mb_strtolower(ltrim($v, '#@')) : $v)->unique()->values()->all();
        }
        if (! count($data['keywords']) && ! count($data['hashtags']) && ! count($data['public_accounts'])) {
            throw ValidationException::withMessages(['keywords' => 'Isi minimal satu keyword, hashtag, atau akun publik.']);
        }
        $item = DB::transaction(function () use ($r, $data, $item) {
            $attributes = collect($data)->except(['keywords', 'hashtags', 'exclusions'])->all();
            $item ??= new MonitoringProject(['user_id' => $r->user()->id, 'monitoring_mode' => 'public_listening', 'is_demo' => false]);
            $item->fill($attributes)->save();
            foreach (['keywords', 'hashtags', 'exclusions'] as $relation) {
                $item->$relation()->delete();
                $item->$relation()->createMany(array_map(fn ($v) => ['value' => $v], $data[$relation]));
            }
            AuditLog::create(['user_id' => $r->user()->id, 'event' => 'public_project.saved', 'metadata' => ['project_id' => $item->id]]);

            return $item->load(['keywords', 'hashtags', 'exclusions']);
        });

        return response()->json($item, $project ? 200 : 201);
    }

    public function collect(Request $r, int $project, PublicListening $listening)
    {
        return response()->json(['collection_ids' => $listening->dispatch($this->owned($r, $project)), 'message' => 'Query publik diantrikan. Hasil terbatas pada cakupan sumber; periksa status koleksi.'], 202);
    }

    public function jobs(Request $r, int $project)
    {
        $item = $this->owned($r, $project);

        return CollectionJob::where('monitoring_project_id', $item->id)->latest('id')->limit(30)->get();
    }

    public function template()
    {
        return response("platform,external_id,username,text,permalink,published_at,engagement\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="public-listening-template.csv"']);
    }

    public function import(Request $r, int $project, PublicListening $listening)
    {
        $item = $this->owned($r, $project)->load(['keywords', 'hashtags', 'exclusions']);
        abort_unless($item->monitoring_mode === 'public_listening', 422);
        $r->validate(['file' => 'required|file|max:2048', 'source_name' => 'required|string|max:150']);
        $stream = fopen($r->file('file')->getRealPath(), 'r');
        $rows = [];
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            $expected = ['platform', 'external_id', 'username', 'text', 'permalink', 'published_at', 'engagement'];
            if ($header !== $expected) {
                throw ValidationException::withMessages(['file' => 'Header CSV harus: '.implode(',', $expected)]);
            }
            $line = 1;
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $line++;
                if ($row === [null]) {
                    continue;
                }
                if ($line > 1001 || count($row) !== count($header)) {
                    throw ValidationException::withMessages(['file' => 'CSV maksimal 1.000 baris dengan 7 kolom. Kesalahan di baris '.$line]);
                }
                $record = array_combine($header, $row);
                $validator = Validator::make($record, ['platform' => 'required|in:instagram,facebook,threads,tiktok,x', 'external_id' => 'required|string|max:190',
                    'username' => ['nullable', 'string', 'max:100', 'regex:/^@?[a-zA-Z0-9_.]+$/'], 'text' => 'required|string|max:50000',
                    'permalink' => 'required|url:https|max:2048', 'published_at' => 'required|date', 'engagement' => 'nullable|integer|min:0|max:9223372036854775807']);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['file' => 'Baris '.$line.': '.$validator->errors()->first()]);
                }
                $host = strtolower(parse_url($record['permalink'], PHP_URL_HOST) ?? '');
                $allowed = match ($record['platform']) {
                    'instagram' => ['instagram.com', 'www.instagram.com'],
                    'facebook' => ['facebook.com', 'www.facebook.com', 'm.facebook.com'],
                    'threads' => ['threads.net', 'www.threads.net', 'threads.com', 'www.threads.com'],
                    'tiktok' => ['tiktok.com', 'www.tiktok.com'],
                    'x' => ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com'],
                };
                if (! in_array($host, $allowed, true) || parse_url($record['permalink'], PHP_URL_USER) || parse_url($record['permalink'], PHP_URL_QUERY) || parse_url($record['permalink'], PHP_URL_FRAGMENT)) {
                    throw ValidationException::withMessages(['file' => 'Baris '.$line.': gunakan URL postingan platform tanpa parameter, fragmen, atau kredensial.']);
                }
                $record['username'] = $record['username'] ? mb_strtolower(ltrim($record['username'], '@')) : null;
                $record['published_at'] = Carbon::parse($record['published_at'])->utc();
                preg_match_all('/#([\pL\pN_]+)/u', $record['text'], $tags);
                $record['hashtags'] = $tags[1];
                $record['engagement'] = $record['engagement'] === '' ? null : (int) $record['engagement'];
                $rows[] = $record;
            }
        } finally {
            fclose($stream);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'CSV tidak berisi data.']);
        }
        $result = DB::transaction(function () use ($rows, $item, $r, $listening) {
            $inserted = 0;
            $duplicates = 0;
            $excluded = 0;
            foreach ($rows as $row) {
                if (! $listening->matches($item, $row)) {
                    $excluded++;

                    continue;
                }
                $post = SocialPost::firstOrCreate(['monitoring_project_id' => $item->id, 'platform' => $row['platform'], 'external_id' => $row['external_id']],
                    array_merge($row, ['source_type' => 'public_import', 'collected_at' => now(), 'is_demo' => false,
                        'provenance' => ['provider' => $r->input('source_name'), 'method' => 'csv_import', 'visibility' => 'public_asserted_by_importer', 'imported_at' => now()->toIso8601String(), 'imported_by' => $r->user()->id]]));
                $post->wasRecentlyCreated ? $inserted++ : $duplicates++;
            }
            $counts = compact('inserted', 'duplicates', 'excluded');
            CollectionJob::create(['monitoring_project_id' => $item->id, 'platform' => 'import', 'status' => 'completed', 'records_collected' => $inserted, 'pages_collected' => 1, 'started_at' => now(), 'finished_at' => now(),
                'coverage' => array_merge($counts, ['scope' => 'imported_public_dataset', 'provider' => $r->input('source_name'), 'full_platform_coverage' => false, 'comments' => 'not_imported'])]);
            if ($inserted) {
                $item->update(['last_successful_collection_at' => now()]);
            }
            AuditLog::create(['user_id' => $r->user()->id, 'event' => 'public_project.imported', 'metadata' => ['project_id' => $item->id] + $counts]);

            return $counts;
        });

        return $result + ['message' => 'Impor selesai. Data di luar aturan proyek dilewati; duplikat tidak ditambahkan.'];
    }

    private function owned(Request $r, int $project): MonitoringProject
    {
        return app(IntelligenceQuery::class)->projects($r->user()->id)->findOrFail($project);
    }
}
