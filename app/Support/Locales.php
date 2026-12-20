<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The languages the reporting pages are offered in (config/pitovault.php,
 * "locales") and which one a visitor gets.
 */
class Locales
{
    public const SESSION_KEY = 'locale';

    /**
     * @return array<string, array{name: string, draft: bool}>
     */
    public static function all(): array
    {
        return config('pitovault.locales', []);
    }

    public static function isSupported(?string $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::all());
    }

    public static function isDraft(string $locale): bool
    {
        return (bool) (self::all()[$locale]['draft'] ?? false);
    }

    /**
     * The session choice, else the browser's preferred supported language,
     * else APP_LOCALE.
     */
    public static function chosenFor(Request $request): string
    {
        $chosen = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (self::isSupported($chosen)) {
            return $chosen;
        }

        if ($request->headers->has('Accept-Language')) {
            $preferred = self::preferredFromBrowser($request);

            if ($preferred !== null) {
                return $preferred;
            }
        }

        return config('app.locale');
    }

    /**
     * Matches the browser's languages in order of preference, ignoring the
     * region (pt-BR and pt-PT both get Portuguese).
     */
    private static function preferredFromBrowser(Request $request): ?string
    {
        foreach ($request->getLanguages() as $language) {
            $base = strtolower(strtok(str_replace('-', '_', $language), '_'));

            if (self::isSupported($base)) {
                return $base;
            }
        }

        return null;
    }
}
