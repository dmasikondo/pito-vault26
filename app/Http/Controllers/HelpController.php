<?php

namespace App\Http\Controllers;

use App\Support\HelpSite;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The help guides from docs/, served by the app so they open on networks that block GitHub Pages.
 */
class HelpController extends Controller
{
    public function show(HelpSite $helpSite, ?string $page = null): View
    {
        $guide = $helpSite->page($page ?? '');

        abort_if($guide === null, 404);

        return view('help.show', [
            'guide' => $guide,
            'isHome' => $page === null,
        ]);
    }

    public function asset(HelpSite $helpSite, string $path): BinaryFileResponse
    {
        $file = $helpSite->assetPath($path);

        abort_if($file === null, 404);

        return response()->file($file, [
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
