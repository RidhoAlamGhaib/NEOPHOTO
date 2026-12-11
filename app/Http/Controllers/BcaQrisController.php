<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * BCA SNAP QRIS (MPM): the two endpoints BCA calls on this website
 * (developer.bca.co.id/id/Dokumentasi: "OAuth2.0 (SNAP)", "Signature (SNAP)", "SNAP QRIS Notification").
 *
 *   POST /openapi/v1.0/access-token/b2b   BCA asks for a token (OAuth & Signature v2.0)
 *   POST /openapi/v1.0/qr/qr-mpm-notify   BCA reports a QRIS payment (SNAP QRIS Notification v2.1)
 *
 * Token request:  X-SIGNATURE = SHA256withRSA(X-CLIENT-KEY + "|" + X-TIMESTAMP), signed
 *                 with BCA's private key, checked here with BCA's public key.
 * Notification:   X-SIGNATURE = HMAC-SHA512(client secret,
 *                   METHOD + ":" + relative URL + ":" + token + ":" + sha256hex(minified body) + ":" + X-TIMESTAMP)
 * Settings: config/services.php "bca" (BCA_SNAP_* in .env).
 * Payments land in the bca_qris_notifications table.
 */
class BcaQrisController extends Controller
{
    private const TOKEN_SERVICE = '73';     // SNAP service code: access token B2B

    private const NOTIFY_SERVICE = '52';    // SNAP service code: QRIS MPM notify

    /**
     * @param  array<string, mixed>  $extra
     */
    private static function snap(string $http, string $service, string $case, string $message, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'responseCode' => $http.$service.$case,
            'responseMessage' => $message,
        ], $extra), (int) $http)->header('X-TIMESTAMP', Carbon::now('Asia/Jakarta')->format('Y-m-d\TH:i:sP'));
    }

    private static function cfg(string $key, mixed $default = ''): mixed
    {
        return config('services.bca.'.$key, $default);
    }

    /**
     * BCA's public key, as BCA hands it out: a PEM text (one line with \n is fine), just
     * the base64 part ("MIIBIjANBg..."), or a .pem file (absolute path, or relative to the
     * project, e.g. storage/app/bca/bca_public.pem).
     */
    private static function bcaPublicKey(): \OpenSSLAsymmetricKey|false
    {
        $pem = trim((string) self::cfg('public_key'), " \t\n\r\0\x0B\"'");
        if ($pem !== '' && ! str_contains($pem, '-----BEGIN')) {
            // A file: absolute, or relative to the project (storage/app/bca/bca_public.pem).
            $file = is_file($pem) ? $pem : (is_file(base_path($pem)) ? base_path($pem) : null);
            if ($file !== null) {
                $pem = trim((string) file_get_contents($file));
            }
        }
        $pem = str_replace(['\r\n', '\n'], "\n", $pem);    // a .env value written on one line
        // Rebuild a clean PEM from the base64 part: also takes "-----BEGIN PUBLIC KEY-----MIIB...
        // -----END PUBLIC KEY-----" written on one line, which OpenSSL refuses as it is.
        $type = 'PUBLIC KEY';
        $b64 = $pem;
        if (preg_match('/-----BEGIN ([A-Z ]+)-----(.*?)-----END \1-----/s', $pem, $m)) {
            [$type, $b64] = [$m[1], $m[2]];
        }
        $b64 = (string) preg_replace('/\s+/', '', $b64);
        if ($b64 !== '' && preg_match('#^[A-Za-z0-9+/]+=*$#', $b64)) {
            $pem = "-----BEGIN {$type}-----\n".chunk_split($b64, 64, "\n")."-----END {$type}-----";
        }
        $key = $pem !== '' ? openssl_pkey_get_public($pem) : false;
        if (! $key) {
            Log::error('[bca] public key: '.($pem === ''
                ? 'BCA_SNAP_PUBLIC_KEY kosong'
                : 'BCA_SNAP_PUBLIC_KEY tidak bisa dibaca sebagai public key (awalnya: '.Str::limit($pem, 30).')'));
        }

        return $key;
    }

    private static function validTimestamp(string $ts): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,3})?([+-]\d{2}:\d{2}|Z)$/', $ts)) {
            return false;
        }
        try {
            $t = Carbon::parse($ts);
        } catch (\Throwable $e) {
            return false;
        }

        // Allow some clock drift between BCA and this server.
        return abs($t->diffInSeconds(Carbon::now(), false)) <= (int) self::cfg('timestamp_tolerance', 600);
    }

    /** The body with whitespace outside strings removed (byte-exact otherwise). */
    private static function minifiedBody(Request $r): string
    {
        $raw = (string) $r->getContent();
        $out = '';
        $inString = false;
        $len = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $c = $raw[$i];
            if ($inString) {
                $out .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $out .= $raw[++$i];
                } elseif ($c === '"') {
                    $inString = false;
                }
            } elseif ($c === '"') {
                $inString = true;
                $out .= $c;
            } elseif (! ctype_space($c)) {
                $out .= $c;
            }
        }

        return $out;
    }

    /** POST /openapi/v1.0/access-token/b2b */
    public function token(Request $r): JsonResponse
    {
        $clientKey = (string) $r->header('X-CLIENT-KEY', '');
        $ts = (string) $r->header('X-TIMESTAMP', '');
        $sig = (string) $r->header('X-SIGNATURE', '');
        foreach (['X-CLIENT-KEY' => $clientKey, 'X-TIMESTAMP' => $ts, 'X-SIGNATURE' => $sig] as $name => $v) {
            if ($v === '') {
                return self::snap('400', self::TOKEN_SERVICE, '02', "Invalid mandatory field [{$name}]");
            }
        }
        if (! self::validTimestamp($ts)) {
            return self::snap('400', self::TOKEN_SERVICE, '01', 'Invalid field format [X-TIMESTAMP]');
        }
        if ((string) $r->input('grantType', '') !== 'client_credentials') {
            return self::snap('400', self::TOKEN_SERVICE, '01', 'Invalid field format [grantType]');
        }
        $clientId = (string) self::cfg('client_id');
        if ($clientId === '' || ! hash_equals($clientId, $clientKey)) {
            Log::warning('[bca] token: unknown X-CLIENT-KEY '.Str::limit($clientKey, 40));

            return self::snap('401', self::TOKEN_SERVICE, '00', 'Unauthorized. [Unknown client]');
        }
        $key = self::bcaPublicKey();
        if (! $key) {

            return self::snap('500', self::TOKEN_SERVICE, '00', 'General Error');
        }
        $ok = openssl_verify($clientKey.'|'.$ts, (string) base64_decode($sig, true), $key, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            Log::warning('[bca] token: bad X-SIGNATURE');

            return self::snap('401', self::TOKEN_SERVICE, '00', 'Unauthorized. [Signature]');
        }
        $ttl = (int) self::cfg('token_ttl', 900);
        $token = Str::random(64);
        Cache::put('bca:token:'.hash('sha256', $token), $clientKey, $ttl);

        return self::snap('200', self::TOKEN_SERVICE, '00', 'Successful', [
            'accessToken' => $token,
            'tokenType' => 'bearer',
            'expiresIn' => (string) $ttl,
        ]);
    }

    /** POST /openapi/v1.0/qr/qr-mpm-notify */
    public function notify(Request $r): JsonResponse
    {
        $s = self::NOTIFY_SERVICE;
        $auth = (string) $r->header('Authorization', '');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : '';
        if ($token === '' || ! Cache::has('bca:token:'.hash('sha256', $token))) {
            return self::snap('401', $s, '01', 'Invalid Token (B2B)');
        }
        $ts = (string) $r->header('X-TIMESTAMP', '');
        $sig = (string) $r->header('X-SIGNATURE', '');
        $extId = (string) $r->header('X-EXTERNAL-ID', '');
        foreach (['X-TIMESTAMP' => $ts, 'X-SIGNATURE' => $sig, 'X-EXTERNAL-ID' => $extId,
            'X-PARTNER-ID' => (string) $r->header('X-PARTNER-ID', ''),
            'CHANNEL-ID' => (string) $r->header('CHANNEL-ID', '')] as $name => $v) {
            if ($v === '') {
                return self::snap('400', $s, '02', "Invalid Mandatory Field {$name}");
            }
        }
        if (! self::validTimestamp($ts)) {
            return self::snap('400', $s, '01', 'Invalid field format [X-TIMESTAMP]');
        }
        $secret = (string) self::cfg('client_secret');
        if ($secret === '') {
            Log::error('[bca] notify: services.bca.client_secret missing');

            return self::snap('500', $s, '00', 'General Error');
        }
        // Relative URL as BCA sent it (path + query string, if any).
        $path = '/'.ltrim((string) $r->getRequestUri(), '/');
        $stringToSign = strtoupper($r->getMethod()).':'.$path.':'.$token.':'
            .strtolower(hash('sha256', self::minifiedBody($r))).':'.$ts;
        $expected = base64_encode(hash_hmac('sha512', $stringToSign, $secret, true));
        if (! hash_equals($expected, $sig)) {
            Log::warning('[bca] notify: bad X-SIGNATURE');

            return self::snap('401', $s, '00', 'Unauthorized. [Signature]');
        }
        // CHANNEL-ID and X-PARTNER-ID BCA uses for this merchant (BCA's SIT: a wrong one of
        // either is "Unauthorized. [Unknown client]").
        $channelId = trim((string) self::cfg('channel_id'));
        $partnerId = trim((string) self::cfg('partner_id'));
        $gotChannel = (string) $r->header('CHANNEL-ID');
        $gotPartner = (string) $r->header('X-PARTNER-ID');
        if (($channelId !== '' && ! hash_equals($channelId, $gotChannel))
            || ($partnerId !== '' && ! hash_equals($partnerId, $gotPartner))) {
            Log::warning('[bca] notify: unknown client (CHANNEL-ID '.Str::limit($gotChannel, 20)
                .', X-PARTNER-ID '.Str::limit($gotPartner, 20).')');

            return self::snap('401', $s, '00', 'Unauthorized. [Unknown client]');
        }
        // X-EXTERNAL-ID is unique per day: a second request with the same one is a conflict.
        $extKey = 'bca:ext:'.Carbon::now('Asia/Jakarta')->format('Ymd').':'.$extId;
        if (! Cache::add($extKey, 1, 86400)) {
            return self::snap('409', $s, '00', 'Conflict');
        }

        $in = $r->json()->all();
        $partnerRef = trim((string) ($in['originalPartnerReferenceNo'] ?? ''));
        $status = trim((string) ($in['latestTransactionStatus'] ?? ''));
        if ($partnerRef === '' || $status === '') {
            Cache::forget($extKey);

            return self::snap('400', $s, '02', 'Invalid Mandatory Field '
                .($partnerRef === '' ? 'originalPartnerReferenceNo' : 'latestTransactionStatus'));
        }
        $amount = $in['amount']['value'] ?? null;
        $info = is_array($in['additionalInfo'] ?? null) ? $in['additionalInfo'] : [];
        $now = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $row = [
            'reference_no' => mb_substr((string) ($in['originalReferenceNo'] ?? ''), 0, 64) ?: null,
            'status' => mb_substr($status, 0, 4),
            'status_desc' => mb_substr((string) ($in['transactionStatusDesc'] ?? ''), 0, 64) ?: null,
            'amount' => is_numeric($amount) ? (int) round((float) $amount) : null,
            'approval_code' => mb_substr((string) ($in['approvalCode'] ?? $info['approvalCode'] ?? ''), 0, 32) ?: null,
            'external_id' => mb_substr($extId, 0, 64),
            'payload' => json_encode($in, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ];
        try {
            $current = DB::table('bca_qris_notifications')->where('partner_reference_no', $partnerRef)->first();
            if ($current) {
                // A paid order stays paid: a later notification with another status (pending,
                // failed, a resend in the wrong order) must not undo it; only a refund (04) may.
                if ((string) $current->status === '00' && ! in_array($row['status'], ['00', '04'], true)) {
                    Log::warning("[bca] notify {$partnerRef}: status {$row['status']} after 00 (paid) ignored");
                    $row = ['payload' => $row['payload'], 'updated_at' => $now];
                }
                DB::table('bca_qris_notifications')->where('partner_reference_no', $partnerRef)->update($row);
            } else {
                DB::table('bca_qris_notifications')->insert($row + [
                    'partner_reference_no' => mb_substr($partnerRef, 0, 64), 'created_at' => $now]);
            }
        } catch (\Throwable $e) {
            Cache::forget($extKey);                      // let BCA's retry through
            Log::error('[bca] notify '.$partnerRef.': '.$e->getMessage());

            return self::snap('500', $s, '00', 'General Error');
        }
        Log::info("[bca] notify {$partnerRef} status {$status}");

        return self::snap('200', $s, '00', 'Successful');
    }
}
