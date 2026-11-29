<?php

namespace App\Services;

use App\Exceptions\PlatformApiException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class MetaPlatform
{
    public function unified(string $platform): bool
    {
        return $platform === 'instagram' && ($this->configuration($platform)['login_mode'] ?? 'instagram') === 'unified';
    }

    public function configuration(string $platform): array
    {
        abort_unless(in_array($platform, ['instagram', 'threads']), 404);

        return config('intelligence.'.($platform === 'instagram' ? 'meta' : 'threads'));
    }

    public function readiness(string $platform): array
    {
        $config = $this->configuration($platform);
        $redirect = $config['redirect_uri'] ?? '';
        $https = parse_url($redirect, PHP_URL_SCHEME) === 'https';
        $host = parse_url($redirect, PHP_URL_HOST);
        $sameOrigin = $host && $host === parse_url(config('app.url'), PHP_URL_HOST)
            && parse_url(config('app.url'), PHP_URL_SCHEME) === 'https'
            && parse_url($redirect, PHP_URL_PORT) === parse_url(config('app.url'), PHP_URL_PORT);

        $unified = $this->unified($platform);
        $unifiedConfigured = ! $unified || (preg_match('/^[0-9]+$/', (string) ($config['config_id'] ?? '')) && preg_match('/^[0-9]+$/', (string) ($config['instagram_account_id'] ?? '')));

        return ['platform' => $platform, 'login_mode' => $unified ? 'unified' : ($platform === 'instagram' ? 'instagram' : 'threads'),
            'config_id_configured' => ! empty($config['config_id']), 'instagram_account_id_configured' => ! empty($config['instagram_account_id']),
            'client_id_configured' => ! empty($config['client_id']),
            'client_secret_configured' => ! empty($config['client_secret']), 'redirect_uri' => $redirect,
            'https_ready' => $https && $sameOrigin && ! in_array($host, ['localhost', '127.0.0.1', '::1']),
            'ready' => $unifiedConfigured && ! empty($config['client_id']) && ! empty($config['client_secret']) && $https && $sameOrigin && ! in_array($host, ['localhost', '127.0.0.1', '::1']),
            'scope' => $unified ? [] : ($platform === 'instagram' ? ['instagram_business_basic', 'instagram_business_manage_comments'] : array_merge(['threads_basic', 'threads_read_replies'], config('intelligence.public_sources.threads_approved') ? ['threads_keyword_search'] : []))];
    }

    public function authorizationUrl(string $platform, string $state): string
    {
        $config = $this->configuration($platform);

        if ($this->unified($platform)) {
            return 'https://www.facebook.com/dialog/oauth?'.http_build_query([
                'client_id' => $config['client_id'], 'config_id' => $config['config_id'], 'redirect_uri' => $config['redirect_uri'],
                'response_type' => 'code', 'override_default_response_type' => 'true', 'display' => 'page', 'state' => $state,
            ]);
        }

        return ($platform === 'instagram' ? 'https://www.instagram.com/oauth/authorize' : 'https://threads.net/oauth/authorize').'?'.http_build_query([
            'client_id' => $config['client_id'], 'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code', 'scope' => implode(',', $this->readiness($platform)['scope']), 'state' => $state,
        ]);
    }

    public function exchange(string $platform, string $code): array
    {
        $config = $this->configuration($platform);
        if ($this->unified($platform)) {
            // SUAT is not an Instagram Login token and must not be re-exchanged via ig_exchange_token.
            $result = $this->get($platform, 'oauth/access_token', $config['client_id'].'|'.$config['client_secret'], [
                'client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'redirect_uri' => $config['redirect_uri'], 'code' => $code,
            ]);
            if (empty($result['access_token'])) {
                throw new PlatformApiException('invalid_token_response');
            }
            $debug = $this->get($platform, 'debug_token', $config['client_id'].'|'.$config['client_secret'], ['input_token' => $result['access_token']]);
            $data = $debug['data'] ?? [];
            if (($data['is_valid'] ?? false) !== true || (string) ($data['app_id'] ?? '') !== (string) $config['client_id']) {
                throw new PlatformApiException('invalid_token');
            }
            if (! array_key_exists('expires_at', $data) || ! is_numeric($data['expires_at'])) {
                throw new PlatformApiException('unknown_token_expiration');
            }
            $expiry = (int) $data['expires_at'];
            if ($expiry < 0) {
                throw new PlatformApiException('unknown_token_expiration');
            }
            $accessExpiry = (int) ($data['data_access_expires_at'] ?? 0);
            if ($accessExpiry > 0) {
                $expiry = $expiry > 0 ? min($expiry, $accessExpiry) : $accessExpiry;
            }
            if ($expiry > 0 && $expiry <= now()->timestamp) {
                throw new PlatformApiException('token_expired');
            }

            return ['access_token' => $result['access_token'], 'expires_at' => $expiry > 0 ? Carbon::createFromTimestamp($expiry) : null,
                'is_non_expiring' => $expiry === 0, 'verified_permissions' => is_array($data['scopes'] ?? null) ? $data['scopes'] : null];
        }
        $url = $platform === 'instagram' ? 'https://api.instagram.com/oauth/access_token' : 'https://graph.threads.net/oauth/access_token';
        try {
            $response = Http::asForm()->timeout(20)->post($url, ['client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'], 'redirect_uri' => $config['redirect_uri'],
                'grant_type' => 'authorization_code', 'code' => $code]);
        } catch (\Throwable $error) {
            throw new PlatformApiException('network_error');
        }
        $short = $this->decode($response);
        if (empty($short['access_token'])) {
            throw new PlatformApiException('invalid_token_response');
        }
        $long = $this->get($platform, 'access_token', $short['access_token'], [
            'grant_type' => $platform === 'instagram' ? 'ig_exchange_token' : 'th_exchange_token',
            'client_secret' => $config['client_secret'],
        ]);
        if (empty($long['access_token']) || empty($long['expires_in'])) {
            throw new PlatformApiException('invalid_token_response');
        }

        return $long;
    }

    public function get(string $platform, string $path, string $token, array $query = [], ?string $loginMode = null): array
    {
        $this->configuration($platform);
        if (! preg_match('~^[a-zA-Z0-9_/-]+$~', $path)) {
            throw new PlatformApiException('invalid_endpoint');
        }
        $useUnified = $platform === 'instagram' && ($loginMode !== null ? $loginMode === 'unified' : $this->unified($platform));
        $host = $platform === 'instagram' ? ($useUnified ? 'https://graph.facebook.com/' : 'https://graph.instagram.com/') : 'https://graph.threads.net/';
        try {
            $response = Http::withToken($token)->timeout(10)->get($host.$path, $query);
        } catch (\Throwable $error) {
            throw new PlatformApiException('network_error');
        }

        return $this->decode($response);
    }

    public function profile(string $platform, string $token): array
    {
        if ($this->unified($platform)) {
            $id = $this->configuration($platform)['instagram_account_id'] ?? '';
            if (! preg_match('/^[0-9]+$/', (string) $id)) {
                throw new PlatformApiException('instagram_account_id_required');
            }
            // Verify the selected Instagram asset directly; /me represents a system user in this flow.
            try {
                $profile = $this->get($platform, (string) $id, $token, ['fields' => 'id,username']);
            } catch (PlatformApiException $error) {
                if ($error->providerCode !== 100 || $error->providerSubcode !== 33) {
                    throw $error;
                }
                // Ask the system user which assets are assigned; never substitute an unrelated account.
                $assigned = $this->get($platform, 'me/assigned_instagram_accounts', $token, ['fields' => 'id,username', 'limit' => 100]);
                $profile = collect($assigned['data'] ?? [])->first(fn ($account) => is_array($account) && (string) ($account['id'] ?? '') === (string) $id);
                if (! $profile) {
                    $reason = empty($assigned['data']) && empty($assigned['paging']['next']) ? 'instagram_no_assigned_assets' : 'instagram_selected_asset_unavailable';
                    throw new PlatformApiException($reason, $error->httpStatus, $error->providerCode, $error->providerSubcode);
                }
            }
            if ((string) ($profile['id'] ?? '') !== (string) $id) {
                throw new PlatformApiException('invalid_profile');
            }

            return ['user_id' => $profile['id'], 'username' => $profile['username'] ?? null];
        }

        return $this->get($platform, 'me', $token, ['fields' => $platform === 'instagram' ? 'user_id,username' : 'id,username']);
    }

    public function refresh(string $platform, string $token): array
    {
        if ($this->unified($platform)) {
            throw new PlatformApiException('reauthorization_required');
        }

        return $this->get($platform, 'refresh_access_token', $token, ['grant_type' => $platform === 'instagram' ? 'ig_refresh_token' : 'th_refresh_token']);
    }

    private function decode($response): array
    {
        if (! $response->successful() || $response->json('error')) {
            $code = (int) $response->json('error.code');
            $reason = $response->status() === 429 || in_array($code, [4, 17, 32, 613]) ? 'rate_limited' : ($code === 190 ? 'token_expired' : (in_array($code, [10, 200]) || $response->status() === 403 ? 'permission_denied' : 'provider_error'));
            throw new PlatformApiException($reason, $response->status(), $code ?: null,
                is_numeric($response->json('error.error_subcode')) ? (int) $response->json('error.error_subcode') : null);
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new PlatformApiException('invalid_response');
        }

        return $data;
    }
}
