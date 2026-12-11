<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privatePem);
    $this->bcaPrivateKey = $privatePem;

    config([
        'services.bca.client_id' => 'test-client-id',
        'services.bca.client_secret' => 'test-client-secret',
        'services.bca.public_key' => openssl_pkey_get_details($key)['key'],
        'services.bca.partner_id' => '0062',
        'services.bca.channel_id' => '95251',
    ]);
});

function bcaTimestamp(): string
{
    return Carbon::now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
}

function bcaTokenHeaders(string $privatePem, string $clientKey = 'test-client-id'): array
{
    $timestamp = bcaTimestamp();
    openssl_sign($clientKey.'|'.$timestamp, $signature, $privatePem, OPENSSL_ALGO_SHA256);

    return [
        'X-CLIENT-KEY' => $clientKey,
        'X-TIMESTAMP' => $timestamp,
        'X-SIGNATURE' => base64_encode($signature),
    ];
}

/**
 * @param  array<string, mixed>  $body
 * @return array<string, string>
 */
function bcaNotifyHeaders(string $token, array $body, string $externalId = '12345678901234567890123456789012', string $secret = 'test-client-secret', string $channel = '95251', string $partner = '0062'): array
{
    $timestamp = bcaTimestamp();
    $stringToSign = 'POST:/openapi/v1.0/qr/qr-mpm-notify:'.$token.':'
        .strtolower(hash('sha256', json_encode($body))).':'.$timestamp;

    return [
        'Authorization' => 'Bearer '.$token,
        'X-TIMESTAMP' => $timestamp,
        'X-SIGNATURE' => base64_encode(hash_hmac('sha512', $stringToSign, $secret, true)),
        'X-PARTNER-ID' => $partner,
        'X-EXTERNAL-ID' => $externalId,
        'CHANNEL-ID' => $channel,
    ];
}

/**
 * @return array<string, mixed>
 */
function bcaPaymentBody(string $partnerReferenceNo = 'NEO20261202ABC'): array
{
    return [
        'originalReferenceNo' => '123456789012',
        'originalPartnerReferenceNo' => $partnerReferenceNo,
        'latestTransactionStatus' => '00',
        'transactionStatusDesc' => 'Success',
        'amount' => ['value' => '35000.00', 'currency' => 'IDR'],
        'additionalInfo' => ['approvalCode' => 'AB1234'],
    ];
}

test('the access token endpoint gives a token for a valid signature', function () {
    $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->assertOk()
        ->assertJson(['responseCode' => '2007300', 'tokenType' => 'bearer', 'expiresIn' => '900'])
        ->assertJsonStructure(['accessToken']);
});

test('the access token endpoint refuses a bad signature or an unknown client', function () {
    $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($otherKey, $otherPem);

    $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($otherPem))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4017300']);

    $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey, 'someone-else'))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4017300']);
});

test('the BCA public key is read the way BCA hands it out', function () {
    $pem = (string) config('services.bca.public_key');
    $b64 = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
    $forms = [
        'base64 only' => $b64,
        'one line with \\n' => str_replace("\n", '\n', trim($pem)),
        'in quotes' => '"'.$b64.'"',
        'PEM on one line, no breaks' => '-----BEGIN PUBLIC KEY-----'.$b64.'-----END PUBLIC KEY-----',
    ];
    foreach ($forms as $form => $value) {
        config(['services.bca.public_key' => $value]);
        $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
            ->assertOk()->assertJsonPath('responseCode', '2007300');
    }

    $dir = storage_path('app/bca-test');
    @mkdir($dir, 0700, true);
    file_put_contents($dir.'/bca_public.pem', $pem);
    foreach ([$dir.'/bca_public.pem', 'storage/app/bca-test/bca_public.pem'] as $path) {
        config(['services.bca.public_key' => $path]);
        $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
            ->assertOk()->assertJsonPath('responseCode', '2007300');
    }
    @unlink($dir.'/bca_public.pem');
    @rmdir($dir);

    config(['services.bca.public_key' => '']);
    $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->assertStatus(500)->assertJsonPath('responseMessage', 'General Error');
});

test('the access token endpoint needs the SNAP headers', function () {
    $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'])
        ->assertStatus(400)
        ->assertJson(['responseCode' => '4007302']);
});

test('a signed payment notification is stored', function () {
    $token = $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->json('accessToken');
    $body = bcaPaymentBody();

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body))
        ->assertOk()
        ->assertJson(['responseCode' => '2005200']);

    $row = DB::table('bca_qris_notifications')->where('partner_reference_no', 'NEO20261202ABC')->first();
    expect($row)->not->toBeNull()
        ->and($row->status)->toBe('00')
        ->and((int) $row->amount)->toBe(35000)
        ->and($row->approval_code)->toBe('AB1234');
});

test('a notification with a wrong signature or token is refused', function () {
    $token = $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->json('accessToken');
    $body = bcaPaymentBody();

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body, secret: 'wrong-secret'))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4015200']);

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders('not-a-token', $body))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4015201', 'responseMessage' => 'Invalid Token (B2B)']);

    expect(DB::table('bca_qris_notifications')->count())->toBe(0);
});

test('a notification with a wrong CHANNEL-ID or X-PARTNER-ID is an unknown client', function () {
    $token = $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->json('accessToken');
    $body = bcaPaymentBody();

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body, '11111111111111111111111111111111', channel: '99999'))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4015200', 'responseMessage' => 'Unauthorized. [Unknown client]']);

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body, '22222222222222222222222222222222', partner: '9999'))
        ->assertStatus(401)
        ->assertJson(['responseCode' => '4015200', 'responseMessage' => 'Unauthorized. [Unknown client]']);

    expect(DB::table('bca_qris_notifications')->count())->toBe(0);

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body, '33333333333333333333333333333333'))
        ->assertOk()
        ->assertJson(['responseCode' => '2005200']);
});

test('a paid order stays paid when a later notification has another status', function () {
    $token = $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->json('accessToken');
    $paid = bcaPaymentBody();
    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $paid, bcaNotifyHeaders($token, $paid, '44444444444444444444444444444444'))
        ->assertOk();

    $pending = array_merge($paid, ['latestTransactionStatus' => '03', 'transactionStatusDesc' => 'Pending']);
    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $pending, bcaNotifyHeaders($token, $pending, '55555555555555555555555555555555'))
        ->assertOk()->assertJson(['responseCode' => '2005200']);
    expect(DB::table('bca_qris_notifications')->value('status'))->toBe('00');

    $refund = array_merge($paid, ['latestTransactionStatus' => '04', 'transactionStatusDesc' => 'Refunded']);
    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $refund, bcaNotifyHeaders($token, $refund, '66666666666666666666666666666666'))
        ->assertOk();
    expect(DB::table('bca_qris_notifications')->value('status'))->toBe('04');
});

test('the same X-EXTERNAL-ID twice in a day is a conflict', function () {
    $token = $this->postJson('/openapi/v1.0/access-token/b2b', ['grantType' => 'client_credentials'], bcaTokenHeaders($this->bcaPrivateKey))
        ->json('accessToken');
    $body = bcaPaymentBody();

    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body))->assertOk();
    $this->postJson('/openapi/v1.0/qr/qr-mpm-notify', $body, bcaNotifyHeaders($token, $body))
        ->assertStatus(409)
        ->assertJson(['responseCode' => '4095200']);
});
