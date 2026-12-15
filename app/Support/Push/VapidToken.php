<?php

namespace App\Support\Push;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use RuntimeException;

/**
 * Signs the VAPID token (RFC 8292) that authorises PitoVault to send a push
 * to a browser's push service. Uses ES256 (ECDSA on P-256 with SHA-256)
 * through PHP's OpenSSL extension, so no extra package is needed.
 */
class VapidToken
{
    /**
     * How long a signed token stays valid. Push services accept up to 24 hours.
     */
    private const LIFETIME_HOURS = 12;

    public function __construct(
        public readonly string $publicKey,
        private readonly string $privateKeyPem,
        public readonly string $subject,
    ) {}

    /**
     * Build from config/pitovault.php, or null when push is not set up.
     */
    public static function fromConfig(): ?self
    {
        $publicKey = config('pitovault.push.public_key');
        $privateKey = config('pitovault.push.private_key');

        if (blank($publicKey) || blank($privateKey)) {
            return null;
        }

        return new self($publicKey, (string) base64_decode($privateKey, strict: true), (string) config('pitovault.push.subject'));
    }

    /**
     * A new P-256 key pair: the public key as browsers expect it (the raw
     * uncompressed point, base64url) and the private key as a one-line
     * base64-encoded PEM for .env.
     *
     * @return array{public: string, private: string}
     */
    public static function generateKeys(): array
    {
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $key = openssl_pkey_new($options);
        $configPath = null;

        // PHP builds without an openssl.cnf (common on Windows) need one to create keys.
        if ($key === false) {
            $configPath = tempnam(sys_get_temp_dir(), 'openssl');
            file_put_contents($configPath, "[req]\ndefault_bits = 2048\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\n");
            $options['config'] = $configPath;
            $key = openssl_pkey_new($options);
        }

        try {
            if ($key === false || ! openssl_pkey_export($key, $privatePem, null, $configPath ? ['config' => $configPath] : null)) {
                throw new RuntimeException('OpenSSL could not create a P-256 key pair.');
            }
        } finally {
            if ($configPath !== null) {
                @unlink($configPath);
            }
        }

        $ec = openssl_pkey_get_details($key)['ec'];
        $publicPoint = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

        return [
            'public' => self::base64Url($publicPoint),
            'private' => base64_encode($privatePem),
        ];
    }

    /**
     * The signed JWT for a push endpoint. Its audience is the endpoint's origin.
     */
    public function for(string $endpoint, ?CarbonInterface $now = null): string
    {
        $parts = parse_url($endpoint);

        if (! isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('The push endpoint is not a valid URL.');
        }

        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $expires = ($now ?? Date::now())->copy()->addHours(self::LIFETIME_HOURS)->getTimestamp();

        $signingInput = self::base64Url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::base64Url(json_encode(['aud' => $audience, 'exp' => $expires, 'sub' => $this->subject], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($signingInput, $derSignature, $this->privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The push private key could not sign the VAPID token.');
        }

        return $signingInput.'.'.self::base64Url(self::derToRaw($derSignature));
    }

    /**
     * The Authorization header value for a push request.
     */
    public function header(string $endpoint): string
    {
        return "vapid t={$this->for($endpoint)}, k={$this->publicKey}";
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * OpenSSL returns an ASN.1 DER signature; JWT needs the two 32-byte
     * integers r and s joined together.
     */
    public static function derToRaw(string $der): string
    {
        $offset = 2;

        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7F;
        }

        $integers = [];

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $integers[] = str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $integers[0].$integers[1];
    }
}
