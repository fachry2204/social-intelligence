<?php

namespace App\Http\Controllers;

use App\Exceptions\PlatformApiException;
use App\Jobs\CollectConnectedAccount;
use App\Models\AuditLog;
use App\Models\CollectionJob;
use App\Models\MonitoringProject;
use App\Models\SocialConnection;
use App\Services\MetaPlatform;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SocialIntegrationController extends Controller
{
    public function __construct(private MetaPlatform $meta) {}

    public function start(Request $request, string $platform)
    {
        abort_unless($request->user()->role?->name === 'admin', 403);
        abort_unless($this->meta->readiness($platform)['ready'], 422, 'Lengkapi App ID, App Secret, callback HTTPS, serta Configuration ID dan ID akun Instagram untuk Unified login.');
        $state = Str::random(64);
        $request->session()->put('social_oauth.'.$platform, ['hash' => hash('sha256', $state), 'user_id' => $request->user()->id, 'expires' => now()->addMinutes(10)->timestamp]);

        return ['url' => $this->meta->authorizationUrl($platform, $state)];
    }

    public function callback(Request $request, string $platform)
    {
        $this->meta->configuration($platform);
        $pending = $request->session()->pull('social_oauth.'.$platform);
        $state = $request->query('state');
        abort_unless(is_array($pending) && is_string($state) && hash_equals($pending['hash'], hash('sha256', $state)) && $pending['user_id'] === $request->user()->id && $pending['expires'] >= now()->timestamp, 403, 'OAuth state tidak valid atau sudah kedaluwarsa. Mulai koneksi kembali.');
        if ($request->has('error')) {
            return redirect('/#/integrations?oauth=denied');
        }
        $data = $request->validate(['code' => 'required|string|max:4096']);
        $stage = 'exchange';
        try {
            $token = $this->meta->exchange($platform, $data['code']);
            $stage = 'profile';
            $profile = $this->meta->profile($platform, $token['access_token']);
            $id = $profile[$platform === 'instagram' ? 'user_id' : 'id'] ?? null;
            if (! $id || empty($profile['username'])) {
                throw new PlatformApiException('invalid_profile');
            }
            $permissions = $token['verified_permissions'] ?? null;
            try {
                if (array_key_exists('verified_permissions', $token)) {
                    $grants = null;
                } else {
                    $grants = $this->meta->get($platform, 'me/permissions', $token['access_token']);
                    $permissions = collect($grants['data'] ?? [])->where('status', 'granted')->pluck('permission')->values()->all();
                }
            } catch (PlatformApiException $error) { /* Unknown grants stay null, never claim requested grants were granted. */
            }
            DB::transaction(function () use ($request, $platform, $token, $profile, $id, $permissions) {
                $connection = SocialConnection::updateOrCreate(['user_id' => $request->user()->id, 'platform' => $platform, 'platform_user_id' => (string) $id],
                    ['username' => $profile['username'], 'status' => 'connected', 'permissions' => $permissions, 'last_connected_at' => now(),
                        'login_mode' => $this->meta->unified($platform) ? 'unified' : ($platform === 'instagram' ? 'instagram' : 'threads')]);
                $connection->token()->updateOrCreate([], ['access_token' => $token['access_token'],
                    'expires_at' => $token['expires_at'] ?? (isset($token['expires_in']) ? now()->addSeconds((int) $token['expires_in']) : null),
                    'is_non_expiring' => $token['is_non_expiring'] ?? false, 'refreshed_at' => now()]);
                AuditLog::create(['user_id' => $request->user()->id, 'event' => 'social.connected', 'metadata' => ['connection_id' => $connection->id, 'platform' => $platform]]);
            });
        } catch (PlatformApiException $error) {
            // Only controlled reasons and numeric provider codes: never persist code, token, URL, or provider text.
            $diagnostic = ['platform' => $platform, 'stage' => $stage, 'reason' => $error->reason,
                'http_status' => $error->httpStatus, 'provider_code' => $error->providerCode, 'provider_subcode' => $error->providerSubcode];
            AuditLog::create(['user_id' => $request->user()->id, 'event' => 'social.connection_failed', 'metadata' => $diagnostic]);

            return redirect('/#/integrations?'.http_build_query(['oauth' => 'failed', 'stage' => $stage, 'reason' => $error->reason,
                'provider_code' => $error->providerCode, 'provider_subcode' => $error->providerSubcode]));
        }

        return redirect('/#/integrations?oauth=connected');
    }

    public function synchronize(Request $request, int $connection)
    {
        $account = SocialConnection::where('user_id', $request->user()->id)->findOrFail($connection);
        abort_unless($request->user()->role?->name === 'admin', 403);
        abort_unless($account->status === 'connected' && $account->token?->isUsable(), 422, 'Koneksi tidak aktif atau token kedaluwarsa. Hubungkan kembali akun.');
        $project = MonitoringProject::firstOrCreate(['user_id' => $request->user()->id, 'name' => 'Akun resmi @'.$account->username.' · '.$account->platform, 'is_demo' => false],
            ['description' => 'Postingan dan komentar dari akun yang diotorisasi melalui API resmi.', 'platforms' => [$account->platform], 'status' => 'paused', 'starts_at' => now()->toDateString()]);
        if (CollectionJob::where('monitoring_project_id', $project->id)->whereIn('status', ['queued', 'running'])->exists()) {
            abort(409, 'Sinkronisasi akun ini masih berlangsung.');
        }
        $job = CollectionJob::create(['monitoring_project_id' => $project->id, 'platform' => $account->platform, 'status' => 'queued', 'coverage' => ['connection_id' => $account->id, 'scope' => 'authorized_account_only']]);
        try {
            CollectConnectedAccount::dispatch($account->id, $job->id);
        } catch (\Throwable $error) {
            $job->update(['status' => 'failed']);

            return response()->json(['message' => 'Queue belum tersedia. Jalankan worker dan periksa koneksi antrean.'], 503);
        }

        return response()->json(['message' => 'Sinkronisasi diantrikan. Muat ulang untuk memeriksa hasil.', 'collection_job_id' => $job->id], 202);
    }
}
