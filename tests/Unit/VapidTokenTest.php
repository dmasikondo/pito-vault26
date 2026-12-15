<?php

namespace Tests\Unit;

use App\Support\Push\VapidToken;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class VapidTokenTest extends TestCase
{
    public function test_generated_keys_are_a_raw_p256_public_point_and_a_pem_private_key(): void
    {
        $keys = VapidToken::generateKeys();

        $publicPoint = $this->base64UrlDecode($keys['public']);
        $this->assertSame(65, strlen($publicPoint));
        $this->assertSame("\x04", $publicPoint[0]);
        $this->assertStringContainsString('PRIVATE KEY', base64_decode($keys['private'], strict: true));
    }

    public function test_the_token_is_an_es256_jwt_for_the_push_service_origin_that_verifies_with_the_public_key(): void
    {
        $keys = VapidToken::generateKeys();
        $privatePem = base64_decode($keys['private'], strict: true);
        $now = CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC');

        $jwt = (new VapidToken($keys['public'], $privatePem, 'mailto:admin@pitovault.test'))
            ->for('https://fcm.googleapis.com:443/fcm/send/abc123', $now);

        [$header, $claims, $signature] = explode('.', $jwt);

        $this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode($this->base64UrlDecode($header), true));
        $this->assertSame([
            'aud' => 'https://fcm.googleapis.com:443',
            'exp' => $now->addHours(12)->getTimestamp(),
            'sub' => 'mailto:admin@pitovault.test',
        ], json_decode($this->base64UrlDecode($claims), true));

        $rawSignature = $this->base64UrlDecode($signature);
        $this->assertSame(64, strlen($rawSignature));

        $publicPem = openssl_pkey_get_details(openssl_pkey_get_private($privatePem))['key'];
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $this->rawToDer($rawSignature), $publicPem, OPENSSL_ALGO_SHA256));
    }

    public function test_der_signatures_with_short_or_padded_integers_become_64_bytes(): void
    {
        $r = "\x00".str_repeat("\xFF", 32);
        $s = str_repeat("\x01", 31);
        $der = "\x30".chr(4 + strlen($r) + strlen($s))."\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;

        $raw = VapidToken::derToRaw($der);

        $this->assertSame(str_repeat("\xFF", 32)."\x00".str_repeat("\x01", 31), $raw);
    }

    private function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), strict: true);
    }

    private function rawToDer(string $raw): string
    {
        $integer = function (string $bytes): string {
            $bytes = ltrim($bytes, "\0");

            return (ord($bytes[0]) & 0x80) ? "\0".$bytes : $bytes;
        };

        $r = $integer(substr($raw, 0, 32));
        $s = $integer(substr($raw, 32));

        return "\x30".chr(4 + strlen($r) + strlen($s))."\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
    }
}
