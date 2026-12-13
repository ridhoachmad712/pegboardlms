<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ strtolower($themeColor) === '#206bc4' ? '#305DDE' : $themeColor }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>(function(){try{var t=localStorage.getItem('lms-theme');if(t){document.documentElement.setAttribute('data-bs-theme',t);}}catch(e){}})();</script>
    @if (config('demo.enabled'))<meta name="robots" content="noindex,nofollow">@endif
    <link rel="icon" href="{{ $faviconUrl }}">
    <title>@hasSection('title')@yield('title') — @endif{{ $appName }}</title>
    <link rel="stylesheet" href="{{ asset('tabler/css/tabler.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/lms.css') }}?v={{ filemtime(public_path('css/lms.css')) }}">
    <style>
        @if (strtolower($themeColor) !== '#206bc4')
        :root, [data-bs-theme="light"], [data-bs-theme="dark"]{
            --v3-blue: {{ $themeColor }};
            --tblr-primary: {{ $themeColor }};
            --tblr-primary-rgb: {{ $themeColorRgb }};
            --tblr-primary-darken: color-mix(in srgb, {{ $themeColor }}, #000 12%);
        }
        @endif
        body.lms-auth-body {
            background:
                radial-gradient(circle at 12% 10%, rgba(var(--tblr-primary-rgb), 0.09), transparent 40%),
                radial-gradient(circle at 88% 85%, rgba(var(--tblr-primary-rgb), 0.06), transparent 42%),
                var(--lms-bg);
            min-height: 100svh;
        }
        .lms-auth-theme-btn {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 10;
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 999px;
            border: 1px solid var(--lms-border);
            background: var(--lms-surface);
            color: var(--tblr-body-color);
            display: grid;
            place-items: center;
            box-shadow: var(--lms-shadow-xs);
            cursor: pointer;
        }
        .lms-auth-theme-btn:hover { color: var(--v3-blue); }
        .page.page-center { min-height: 100svh; height: auto; justify-content: flex-start; }
        .page-center > .container-tight { flex-shrink: 0; margin-top: auto; margin-bottom: auto; max-width: 29rem; }
        .lms-auth-card { box-shadow: var(--lms-shadow-md); border-radius: var(--lms-radius-lg) !important; }
        .auth-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; margin-bottom: 1rem; }
        .auth-tabs a {
            display: flex; align-items: center; justify-content: center; min-height: 2.75rem; padding: 0.6rem;
            border: 1px solid var(--lms-border); border-radius: 10px;
            color: var(--tblr-secondary-color); background: var(--lms-surface); text-decoration: none; font-weight: 600;
        }
        .auth-tabs a[aria-current="page"] {
            color: var(--v3-blue); background: var(--v3-blue-soft);
            border-color: rgba(var(--tblr-primary-rgb), 0.35);
        }
        .activation-code-input { font-family: monospace; text-transform: uppercase; letter-spacing: 0.08em; }
        .activation-code-input::placeholder { font-family: var(--lms-font); font-size: 0.875rem; text-transform: none; letter-spacing: normal; }
    </style>
</head>
<body class="d-flex flex-column lms-auth-body">
    <button type="button" class="lms-auth-theme-btn hide-theme-dark" title="Mode gelap" aria-label="Aktifkan mode gelap" onclick="document.documentElement.setAttribute('data-bs-theme','dark');try{localStorage.setItem('lms-theme','dark');}catch(e){}">
        <i class="ti ti-moon fs-3"></i>
    </button>
    <button type="button" class="lms-auth-theme-btn hide-theme-light" title="Mode terang" aria-label="Aktifkan mode terang" onclick="document.documentElement.setAttribute('data-bs-theme','light');try{localStorage.setItem('lms-theme','light');}catch(e){}">
        <i class="ti ti-sun fs-3"></i>
    </button>

    <div class="page page-center">
        <div class="container container-tight py-4">
            @php($loginLogoHeight = max(48, (int) round($logoHeight * 1.45)))
            <div class="text-center mb-4">
                <a href="{{ route('login') }}" class="navbar-brand {{ $hasLogoDark ? '' : 'navbar-brand-autodark' }} d-inline-flex flex-column align-items-center text-decoration-none">
                    <img src="{{ $logoUrl }}" height="{{ $loginLogoHeight }}" alt="{{ $headerTitle }}" class="{{ $hasLogoDark ? 'brand-logo-light' : '' }}" style="max-height:{{ $loginLogoHeight }}px;width:auto;">
                    @if ($hasLogoDark)
                        <img src="{{ $logoDarkUrl }}" height="{{ $loginLogoHeight }}" alt="{{ $headerTitle }}" class="brand-logo-dark" style="max-height:{{ $loginLogoHeight }}px;width:auto;">
                    @endif
                    @unless ($hideHeaderTitle)
                        <span class="fw-bold fs-1 text-primary mt-2" style="letter-spacing:-0.025em;">{{ $headerTitle }}</span>
                    @endunless
                </a>
            </div>

            @yield('content')

            <div class="text-center text-secondary mt-4 small">
                {{ $footerText }}
            </div>
        </div>
    </div>

    <script src="{{ asset('tabler/js/tabler.min.js') }}" defer></script>
</body>
</html>
