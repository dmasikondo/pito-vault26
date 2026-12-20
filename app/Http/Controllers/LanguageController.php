<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    /**
     * Save the visitor's language in their session and return them to the
     * page they were on. Only pages on this site are returned to.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(Locales::all()))],
        ]);

        $request->session()->put(Locales::SESSION_KEY, $validated['locale']);

        $previous = url()->previous();
        $sameSite = parse_url($previous, PHP_URL_HOST) === $request->getHost()
            && ! str_starts_with((string) parse_url($previous, PHP_URL_PATH), '/language');

        return redirect()->to($sameSite ? $previous : route('home'));
    }
}
