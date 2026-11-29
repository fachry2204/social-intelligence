<?php

namespace Database\Seeders;

use App\Models\AiModelVersion;
use App\Models\Alert;
use App\Models\MonitoringProject;
use App\Models\Role;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('intelligence.demo') || ! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo fixtures are only allowed in local/testing with DEMO_MODE=true.');
        }
        DB::transaction(function () {
            $user = User::firstOrCreate(['email' => 'demo@socialintelligence.local'], ['name' => 'Demo Analyst', 'username' => 'demo', 'password' => 'DemoOsint2026!']);
            $user->role()->associate(Role::firstOrCreate(['name' => 'admin']));
            $user->save();
            $model = AiModelVersion::firstOrCreate(['version' => 'demo-fixtures-v1'], ['name' => 'Manually labeled demo fixtures — not AI inference', 'configuration' => ['synthetic' => true]]);
            $fixtures = [
                ['Transportasi publik makin nyaman, halte baru bersih dan petugasnya ramah. #JakartaSelatan', 'POSITIVE', 'Satisfied', 'Transportation', ['transportasi', 'halte']],
                ['Jalan di dekat rumah masih rusak, mohon segera diperbaiki. #Infrastruktur', 'NEGATIVE', 'Disappointed', 'Infrastructure', ['jalan', 'infrastruktur']],
                ['Info jadwal pelayanan kelurahan hari Senin sampai Jumat. #PelayananPublik', 'NEUTRAL', null, 'Public Service', ['pelayanan', 'kelurahan']],
                ['Penanganan banjir cepat, tapi saluran air masih perlu dibersihkan. #BanjirJakarta', 'MIXED', 'Frustrated', 'Environment', ['banjir', 'saluran air']],
                ['Mantap banget, nunggu dua jam baru dilayani 🙃 #PelayananPublik', 'UNCERTAIN', null, 'Public Service', ['antrean', 'pelayanan']],
                ['Taman kota sekarang asri dan enak buat olahraga pagi. #JakartaSelatan', 'POSITIVE', 'Happy', 'Environment', ['taman', 'olahraga']],
                ['Antrean puskesmas panjang, sistem pendaftaran sering error. #PelayananPublik', 'NEGATIVE', 'Frustrated', 'Health', ['puskesmas', 'pendaftaran']],
                ['Diskusi anggaran pendidikan dimulai pukul sembilan. #Pendidikan', 'NEUTRAL', null, 'Education', ['pendidikan', 'anggaran']],
            ];
            $names = ['Pelayanan Publik Jakarta', 'Infrastruktur & Transportasi', 'Lingkungan Jakarta Selatan'];
            foreach ($names as $j => $name) {
                $project = MonitoringProject::firstOrCreate(['user_id' => $user->id, 'name' => $name, 'is_demo' => true], [
                    'description' => 'Proyek contoh sintetis untuk menguji dashboard. Bukan hasil pengumpulan media sosial.',
                    'platforms' => ['instagram', 'threads'], 'status' => $j === 2 ? 'paused' : 'active', 'starts_at' => now()->subDays(30)->toDateString(),
                    'ends_at' => null, 'sentiment_config' => ['uncertainty_threshold' => 0.65],
                ]);
                foreach (['pelayanan publik', 'Jakarta', 'infrastruktur'] as $word) {
                    $project->keywords()->firstOrCreate(['value' => $word]);
                }
                foreach (['JakartaSelatan', 'PelayananPublik', 'BanjirJakarta'] as $tag) {
                    $project->hashtags()->firstOrCreate(['value' => $tag]);
                }
                $project->exclusions()->firstOrCreate(['value' => 'iklan']);
                for ($i = 0; $i < 48; $i++) {
                    $f = $fixtures[($i + $j * 2) % count($fixtures)];
                    $published = now()->startOfDay()->subDays(13 - ($i % 14))->addHours(7 + ($i % 15));
                    preg_match_all('/#([\pL\pN_]+)/u', $f[0], $tags);
                    $post = SocialPost::firstOrCreate(['monitoring_project_id' => $project->id, 'platform' => $i % 3 === 0 ? 'threads' : 'instagram', 'external_id' => 'demo-'.$j.'-'.$i], [
                        'username' => 'demo_warga_'.($i % 12 + 1), 'text' => $f[0], 'hashtags' => $tags[1], 'language' => 'id',
                        'permalink' => null, 'source_type' => 'post', 'availability_status' => 'demo_fixture', 'engagement' => $i % 7 === 0 ? null : 18 + ($i * 17) % 290,
                        'published_at' => $published, 'collected_at' => $published->copy()->addMinutes(10), 'is_demo' => true,
                    ]);
                    $this->analysis($post, $f, $model->id, $published);
                    for ($k = 0; $k < 2; $k++) {
                        $c = $fixtures[($i + $k + 3) % count($fixtures)];
                        $comment = $post->comments()->firstOrCreate(['external_id' => 'demo-comment-'.$j.'-'.$i.'-'.$k], [
                            'username' => 'demo_pendengar_'.(($i + $k) % 18 + 1), 'text' => $c[0], 'permalink' => null, 'availability_status' => 'demo_fixture',
                            'published_at' => $published->copy()->addMinutes(20 + $k), 'collected_at' => $published->copy()->addMinutes(30 + $k), 'engagement' => $k === 0 ? 3 : null,
                        ]);
                        $this->analysis($comment, $c, $model->id, $published);
                    }
                }
                Alert::firstOrCreate(['monitoring_project_id' => $project->id, 'type' => 'demo_notice'], [
                    'severity' => 'info', 'title' => 'Dataset demo siap ditinjau', 'message' => 'Notifikasi contoh. Seluruh percakapan pada proyek ini adalah fixture sintetis, bukan temuan produksi.',
                    'evidence' => ['synthetic' => true, 'model' => 'demo-fixtures-v1'],
                ]);
            }
        });
    }

    private function analysis($record, array $fixture, int $version, $time): void
    {
        $record->analysis()->firstOrCreate(['ai_model_version_id' => $version], [
            'sentiment' => $fixture[1], 'confidence' => $fixture[1] === 'UNCERTAIN' ? 0.42 : 0.89, 'emotion' => $fixture[2],
            'topic' => $fixture[3], 'keywords' => $fixture[4], 'language' => 'id', 'signals' => ['synthetic' => true],
            'entities' => [], 'analyzed_at' => $time,
        ]);
    }
}
