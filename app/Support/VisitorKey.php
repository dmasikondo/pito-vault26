<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Tells one connection from another so limits can be counted, without keeping
 * anyone's internet address. The address is scrambled with the application key
 * and a random value that is thrown away daily; after that, nobody can work
 * out which address a count belonged to.
 */
class VisitorKey
{
    private const SALT_KEY = 'pitovault:visitor-salt';

    private function __construct(
        public readonly string $key,
        public readonly bool $isShared,
    ) {}

    /**
     * Visitors using the Tor address all arrive from the server itself, so they
     * cannot be told apart and share one, larger allowance.
     */
    public static function for(Request $request): self
    {
        $network = self::network($request->ip());

        return $network === null
            ? new self('shared', isShared: true)
            : new self(hash_hmac('sha256', self::salt().$network, (string) config('app.key')), isShared: false);
    }

    /**
     * The part of an address that belongs to one connection: all of an IPv4
     * address, or the first half of an IPv6 address, because one customer is
     * normally given every address that starts with it. Null for the server itself.
     */
    private static function network(?string $address): ?string
    {
        $bytes = $address === null ? false : inet_pton($address);

        if ($bytes === false) {
            return null;
        }

        // An IPv4 address written as IPv6, e.g. ::ffff:203.0.113.7.
        if (strlen($bytes) === 16 && str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) {
            $bytes = substr($bytes, 12);
        }

        $isThisServer = strlen($bytes) === 4 ? $bytes[0] === "\x7f" : $bytes === inet_pton('::1');

        return $isThisServer ? null : bin2hex(strlen($bytes) === 16 ? substr($bytes, 0, 8) : $bytes);
    }

    private static function salt(): string
    {
        return Cache::remember(self::SALT_KEY, Date::now()->endOfDay(), fn (): string => bin2hex(random_bytes(32)));
    }
}
