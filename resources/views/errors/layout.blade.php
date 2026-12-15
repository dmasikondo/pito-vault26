{{--
    Shared shell for every error page.

    Deliberately self-contained: no Vite assets, Flux, web fonts, JavaScript or
    database-backed components, so it still renders when the application is
    partially broken (500/503) and makes no extra requests for Tor visitors.

    Sections: code, headline (layer 1), message (layer 2), illustration (SVG
    shapes drawn on a 480x320 canvas) and actions (defaults to "Return to home").
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex" />
    <title>@hasSection('code') @yield('code') · @endif @yield('headline') — PitoVault</title>
    <link rel="icon" href="/favicon.ico?v=2" sizes="any">
    <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
    <style>
        :root {
            --page: #f6f9fb; --surface: #fff; --ink: #142028; --muted: #4b5f6d; --outline: #1c455a;
            --line: #c0ced8; --shadow: rgba(20, 32, 40, .08);
            --brand: #2596be; --brand-strong: #1c6382; --brand-soft: #afe0ef; --brand-softer: #d5eff7;
            --gold: #f0c988; --gold-strong: #e39532; --danger: #e0544b; --danger-soft: #fde2df;
            color-scheme: light dark;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --page: #0b151b; --surface: #142028; --ink: #edf2f5; --muted: #8fa3b1; --outline: #afe0ef;
                --line: #34454f; --shadow: rgba(0, 0, 0, .4);
                --brand: #45afd2; --brand-strong: #1e7ba0; --brand-soft: #1d526b; --brand-softer: #0f2c3c;
                --gold: #e9ad55; --gold-strong: #d27926; --danger: #f07167; --danger-soft: #4a1f1d;
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; flex-direction: column;
            background: var(--page); color: var(--ink);
            font: 16px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; }
        a:focus-visible { outline: 3px solid var(--brand); outline-offset: 3px; }
        .top { padding: 1rem 1.25rem; }
        .brand { display: inline-flex; align-items: center; gap: .5rem; font-weight: 600; text-decoration: none; border-radius: .5rem; }
        .brand-mark { display: flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; border-radius: .5rem; background: #1e7ba0; color: #fff; }
        .brand-mark svg { width: 1.25rem; height: 1.25rem; }
        main { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 1rem 1rem 3rem; text-align: center; }
        .scene { display: block; width: min(100%, 36rem); height: auto; }
        .scene .st { stroke: var(--outline); stroke-width: 4; stroke-linecap: round; stroke-linejoin: round; }
        .f-page { fill: var(--page); } .f-surface { fill: var(--surface); } .f-ink { fill: var(--ink); } .f-line { fill: var(--line); }
        .f-brand { fill: var(--brand); } .f-strong { fill: var(--brand-strong); } .f-soft { fill: var(--brand-soft); } .f-softer { fill: var(--brand-softer); }
        .f-gold { fill: var(--gold); } .f-gold-strong { fill: var(--gold-strong); } .f-danger { fill: var(--danger); } .f-danger-soft { fill: var(--danger-soft); }
        .s-ink { stroke: var(--ink); } .s-brand { stroke: var(--brand); } .s-strong { stroke: var(--brand-strong); } .s-gold { stroke: var(--gold-strong); } .s-surface { stroke: var(--surface); } .s-line { stroke: var(--line); }
        .layers { position: relative; width: min(100%, 34rem); margin-top: -2rem; }
        .layer-1 {
            position: relative; z-index: 2; width: 88%; margin: 0 auto; padding: .9rem 1.25rem; border-radius: 1rem;
            background: var(--brand-strong); color: #fff; box-shadow: 0 12px 24px -10px var(--shadow);
        }
        .eyebrow { display: block; font-size: .75rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; opacity: .8; }
        h1 { margin: 0; font-size: clamp(1.5rem, 4.5vw, 2.1rem); line-height: 1.2; letter-spacing: -.01em; }
        .layer-2 {
            position: relative; z-index: 1; margin-top: -1.25rem; padding: 2.25rem 1.5rem 1.5rem; border-radius: 1.25rem;
            background: var(--surface); border: 1px solid var(--line); box-shadow: 0 20px 40px -20px var(--shadow);
        }
        .layer-2::before {
            content: ""; position: absolute; z-index: -1; inset: .75rem -.6rem -.6rem; border-radius: 1.25rem;
            background: var(--brand-softer); border: 1px solid var(--line);
        }
        .layer-2::after { content: ""; position: absolute; z-index: -1; inset: 0; border-radius: inherit; background: var(--surface); }
        .layer-2 p { margin: 0; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; margin-top: 1.5rem; }
        .btn {
            display: inline-flex; align-items: center; gap: .5rem; padding: .7rem 1.25rem; border-radius: .75rem;
            font-weight: 600; font-size: .95rem; text-decoration: none; transition: background-color .15s, transform .15s;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn svg { width: 1.1rem; height: 1.1rem; }
        .btn-primary { background: #1e7ba0; color: #fff; }
        .btn-primary:hover { background: #1c6382; }
        .btn-secondary { background: transparent; color: var(--ink); border: 1px solid var(--line); }
        .btn-secondary:hover { background: var(--brand-softer); }
        footer { padding: 1.25rem; text-align: center; font-size: .8rem; color: var(--muted); }
        @media (prefers-reduced-motion: reduce) { .btn { transition: none; } .btn:hover { transform: none; } }
    </style>
</head>
<body>
    <header class="top">
        <a href="{{ route('home') }}" class="brand">
            <span class="brand-mark"><x-app-logo-icon /></span>
            PitoVault
        </a>
    </header>

    <main>
        <svg class="scene" viewBox="0 0 480 320" xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="scene-title">
            <title id="scene-title">@yield('headline')</title>
            <circle class="f-softer" cx="240" cy="160" r="136" />
            <ellipse class="f-line" cx="240" cy="288" rx="160" ry="10" opacity=".55" />
            <path class="s-gold" d="M62 70v16M54 78h16M410 52v12M404 58h12" stroke-width="4" stroke-linecap="round" />
            <circle class="f-brand" cx="420" cy="232" r="5" /><circle class="f-gold" cx="70" cy="226" r="4" /><circle class="f-soft" cx="96" cy="120" r="7" />
            @yield('illustration')
        </svg>

        <div class="layers">
            <div class="layer-1">
                <span class="eyebrow">
                    @hasSection('code')
                        Error @yield('code')
                    @else
                        @yield('eyebrow')
                    @endif
                </span>
                <h1>@yield('headline')</h1>
            </div>
            <div class="layer-2">
                <p>@yield('message')</p>

                <div class="actions">
                    @section('actions')
                        <a href="{{ route('home') }}" class="btn btn-primary">
                            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9.29 1.71a1 1 0 0 1 1.42 0l7 7A1 1 0 0 1 17 10.4h-1v6.1a1.5 1.5 0 0 1-1.5 1.5H12v-4.5a.5.5 0 0 0-.5-.5h-3a.5.5 0 0 0-.5.5V18H5.5A1.5 1.5 0 0 1 4 16.5v-6.1H3a1 1 0 0 1-.71-1.7l7-7Z" clip-rule="evenodd"/></svg>
                            Return to home
                        </a>
                    @show
                </div>
            </div>
        </div>
    </main>

    <footer>PitoVault · Anonymous whistleblowing</footer>
</body>
</html>
