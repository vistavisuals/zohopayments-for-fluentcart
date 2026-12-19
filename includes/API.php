<?php
namespace ZohoPaymentsFC;

if (!defined('ABSPATH')) exit;

class API {
    private Settings $settings;
    private static array $memoryTokens = [];

    public function __construct(Settings $settings) {
        $this->settings = $settings;
    }

    public function base(?string $mode = null): string {
        $isTest = $this->settings->normalizeMode($mode) === 'test';
        return ($isTest ? 'https://paymentssandbox.zoho.' : 'https://payments.zoho.') . $this->settings->tld();
    }

    private static function extractErrorMessage($body, string $fallback): string {
        if (is_array($body)) {
            $candidates = [
                $body['message'] ?? null,
                $body['error'] ?? null,
                $body['error_description'] ?? null,
                $body['errors'][0]['message'] ?? null,
            ];
            foreach ($candidates as $candidate) {
                if (is_scalar($candidate)) {
                    $text = sanitize_text_field((string) $candidate);
                    if ($text !== '') {
                        return $text;
                    }
                }
            }
        }
        return sanitize_text_field($fallback);
    }

    public function token(bool $forceRefresh = false, ?string $mode = null) {
        $m            = $this->settings->normalizeMode($mode);
        $ctxKey       = $this->settings->contextKey($m);
        $transientKey = $this->settings->tokenTransientKey($m);
        $lockKey      = $this->settings->tokenLockKey($m);
        $buffer       = 300;

        if (!$forceRefresh) {
            $mem = self::$memoryTokens[$ctxKey] ?? null;
            if (!empty($mem['access_token']) && ($mem['expires_at'] ?? 0) > (time() + $buffer)) {
                return $mem['access_token'];
            }
            $cached = get_transient($transientKey);
            if (is_array($cached) && !empty($cached['access_token']) && ($cached['expires_at'] ?? 0) > (time() + $buffer)) {
                return (self::$memoryTokens[$ctxKey] = $cached)['access_token'];
            }
        } else {
            $cached = false;
        }

        $acquiredLock = add_option($lockKey, time(), '', false);
        if (!$acquiredLock) {
            if (!$forceRefresh && is_array($cached) && !empty($cached['access_token']) && ($cached['expires_at'] ?? 0) > (time() + 30)) {
                return $cached['access_token'];
            }
            for ($i = 0; $i < 6; $i++) {
                usleep(400000);
                $fresh = get_transient($transientKey);
                if (is_array($fresh) && !empty($fresh['access_token']) && ($fresh['expires_at'] ?? 0) > (time() + $buffer)) {
                    return (self::$memoryTokens[$ctxKey] = $fresh)['access_token'];
                }
            }
            $lockTime = (int)get_option($lockKey, 0);
            if ($lockTime === 0 || (time() - $lockTime) > 30) {
                delete_option($lockKey);
                $acquiredLock = add_option($lockKey, time(), '', false);
            }
        }

        try {
            if (!$forceRefresh) {
                $rechecked = get_transient($transientKey);
                if (is_array($rechecked) && !empty($rechecked['access_token']) && ($rechecked['expires_at'] ?? 0) > (time() + $buffer)) {
                    return (self::$memoryTokens[$ctxKey] = $rechecked)['access_token'];
                }
            }

            $refreshToken = $this->settings->refreshToken($m);
            $clientId     = $this->settings->clientId($m);
            $clientSecret = $this->settings->clientSecret($m);

            if (!$refreshToken || !$clientId || !$clientSecret) {
                return new \WP_Error('zpfc_credentials_missing', __('Zoho Payments OAuth credentials are incomplete. Please connect OAuth in gateway settings.', 'zoho-payments-for-fluentcart'));
            }

            $res = wp_remote_post($this->settings->accountsUrl() . '/oauth/v2/token', [
                'timeout'   => 25,
                'sslverify' => true,
                'headers'   => ['Accept' => 'application/json'],
                'body'      => [
                    'refresh_token' => $refreshToken,
                    'client_id'     => $clientId,
                    'client_secret' => $clientSecret,
                    'grant_type'    => 'refresh_token',
                ],
            ]);

            if (is_wp_error($res)) return $res;

            $code = wp_remote_retrieve_response_code($res);
            $body = json_decode(wp_remote_retrieve_body($res), true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($body) || empty($body['access_token'])) {
                $err = self::extractErrorMessage($body, __('Failed to refresh Zoho Payments access token.', 'zoho-payments-for-fluentcart'));
                return new \WP_Error('zpfc_token_error', $err, ['status' => $code]);
            }

            $cleanToken  = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string) $body['access_token']));
            $accessToken = is_string($cleanToken) ? $cleanToken : '';
            if ($accessToken === '') {
                return new \WP_Error('zpfc_token_error', __('Zoho Payments returned an empty access token.', 'zoho-payments-for-fluentcart'), ['status' => $code]);
            }

            $expiresIn = max(60, (int) ($body['expires_in'] ?? 3600));
            $tokenData = ['access_token' => $accessToken, 'expires_at' => time() + $expiresIn];
            set_transient($transientKey, $tokenData, max(60, $expiresIn - 180));
            self::$memoryTokens[$ctxKey] = $tokenData;

            return $tokenData['access_token'];
        } finally {
            if ($acquiredLock) delete_option($lockKey);
        }
    }

    public function primeToken(string $accessToken, int $expiresIn = 3600, ?string $mode = null): void {
        $m         = $this->settings->normalizeMode($mode);
        $expiresIn = $expiresIn > 0 ? max(60, $expiresIn) : 3600;
        $tokenData = ['access_token' => $accessToken, 'expires_at' => time() + $expiresIn];
        set_transient($this->settings->tokenTransientKey($m), $tokenData, max(60, $expiresIn - 180));
        self::$memoryTokens[$this->settings->contextKey($m)] = $tokenData;
    }

    public function clearTokenCache(?string $mode = null): void {
        $m = $this->settings->normalizeMode($mode);
        unset(self::$memoryTokens[$this->settings->contextKey($m)]);
        delete_transient($this->settings->tokenTransientKey($m));
        delete_option($this->settings->tokenLockKey($m));
    }

    public function request(string $method, string $path, array $body = [], bool $isRetry = false, ?string $mode = null) {
        $m     = $this->settings->normalizeMode($mode);
        $token = $this->token($isRetry, $m);
        if (is_wp_error($token)) return $token;

        $accountId = $this->settings->accountId($m);
        if (!$accountId) {
            return new \WP_Error('zpfc_no_account_id', __('Zoho Payments Account ID is not configured.', 'zoho-payments-for-fluentcart'));
        }

        $url  = $this->base($m) . '/api/v1' . $path . (strpos($path, '?') === false ? '?' : '&') . 'account_id=' . rawurlencode($accountId);
        $args = [
            'method'    => strtoupper($method),
            'timeout'   => 30,
            'sslverify' => true,
            'headers'   => [
                'Authorization' => 'Zoho-oauthtoken ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
        ];
        if (!empty($body) && in_array($args['method'], ['POST', 'PUT', 'PATCH'], true)) {
            $args['body'] = wp_json_encode($body);
        }

        $res = wp_remote_request($url, $args);
        if (is_wp_error($res)) return $res;

        $code = wp_remote_retrieve_response_code($res);
        $raw  = wp_remote_retrieve_body($res);
        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            $data = ['raw_response' => sanitize_text_field($raw)];
        }

        if ($code === 401 && !$isRetry) {
            $this->clearTokenCache($m);
            return $this->request($method, $path, $body, true, $m);
        }

        if ($code >= 400) {
            $err = self::extractErrorMessage($data, __('Zoho Payments API error.', 'zoho-payments-for-fluentcart'));
            return new \WP_Error('zpfc_api_error', $err, ['status' => $code, 'response' => $data]);
        }

        return $data;
    }

    public function createSession(array $data, ?string $mode = null) { return $this->request('POST', '/paymentsessions', $data, false, $mode); }
    public function getSession($id, ?string $mode = null) { return $this->request('GET', '/paymentsessions/' . rawurlencode((string)$id), [], false, $mode); }
    public function getPayment($id, ?string $mode = null) { return $this->request('GET', '/payments/' . rawurlencode((string)$id), [], false, $mode); }
    public function listPayments(array $params = [], ?string $mode = null) { return $this->request('GET', '/payments' . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : ''), [], false, $mode); }

    public function refund($id, $amount, string $reason = 'requested_by_customer', string $description = 'Refund from FluentCart', array $metadata = [], ?string $mode = null) {
        $allowedReasons = ['duplicate', 'fraudulent', 'others', 'requested_by_customer'];
        $cleanReason    = sanitize_key($reason);
        if (!in_array($cleanReason, $allowedReasons, true)) {
            $cleanReason = 'requested_by_customer';
        }
        $cleanDescription = sanitize_text_field($description);
        $cleanDescription = function_exists('mb_substr') ? mb_substr($cleanDescription, 0, 500, 'UTF-8') : substr($cleanDescription, 0, 500);

        $body = [
            'amount'      => (float) number_format((float) $amount, 2, '.', ''),
            'reason'      => $cleanReason,
            'type'        => 'initiated_by_merchant',
            'description' => $cleanDescription,
        ];
        $validMeta = [];
        foreach ($metadata as $item) {
            if (isset($item['key'], $item['value'])) {
                $mKey   = sanitize_text_field((string) $item['key']);
                $mValue = sanitize_text_field((string) $item['value']);
                $validMeta[] = [
                    'key'   => function_exists('mb_substr') ? mb_substr($mKey, 0, 50, 'UTF-8') : substr($mKey, 0, 50),
                    'value' => function_exists('mb_substr') ? mb_substr($mValue, 0, 200, 'UTF-8') : substr($mValue, 0, 200),
                ];
                if (count($validMeta) >= 5) break;
            }
        }
        if ($validMeta) $body['meta_data'] = $validMeta;

        return $this->request('POST', '/payments/' . rawurlencode((string) $id) . '/refunds', $body, false, $mode);
    }

    public static function oauthExchange(string $code, string $clientId, string $clientSecret, string $redirectUri, string $accountsUrl = 'https://accounts.zoho.in') {
        $allowedHosts = ['https://accounts.zoho.in', 'https://accounts.zoho.com'];
        $cleanBase    = rtrim($accountsUrl, '/');
        if (!in_array($cleanBase, $allowedHosts, true)) {
            return new \WP_Error('zpfc_invalid_oauth_host', __('Invalid Zoho OAuth endpoint.', 'zoho-payments-for-fluentcart'));
        }

        $res = wp_remote_post($cleanBase . '/oauth/v2/token', [
            'timeout'   => 30,
            'sslverify' => true,
            'headers'   => ['Accept' => 'application/json'],
            'body'      => [
                'code'          => $code,
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri'  => $redirectUri,
                'grant_type'    => 'authorization_code',
            ],
        ]);
        if (is_wp_error($res)) return $res;

        $codeStatus = wp_remote_retrieve_response_code($res);
        $body       = json_decode(wp_remote_retrieve_body($res), true);
        if ($codeStatus < 200 || $codeStatus >= 300 || json_last_error() !== JSON_ERROR_NONE || !is_array($body) || empty($body['refresh_token'])) {
            $msg = self::extractErrorMessage($body, __('Unable to exchange Zoho authorization code.', 'zoho-payments-for-fluentcart'));
            return new \WP_Error('zpfc_oauth_error', $msg, ['status' => $codeStatus]);
        }

        $cleanRefresh          = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string) $body['refresh_token']));
        $body['refresh_token'] = is_string($cleanRefresh) ? $cleanRefresh : '';
        if ($body['refresh_token'] === '') {
            return new \WP_Error('zpfc_oauth_error', __('Zoho returned an empty refresh token.', 'zoho-payments-for-fluentcart'));
        }
        if (!empty($body['access_token'])) {
            $cleanAccess          = preg_replace('/[\x00-\x1F\x7F]+/', '', trim((string) $body['access_token']));
            $body['access_token'] = is_string($cleanAccess) ? $cleanAccess : '';
        }
        return $body;
    }
}
