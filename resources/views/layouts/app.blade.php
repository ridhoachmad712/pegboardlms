<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ strtolower($themeColor) === '#206bc4' ? '#305DDE' : $themeColor }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    @if (config('demo.enabled'))<meta name="robots" content="noindex,nofollow">@endif
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>(function(){try{var t=localStorage.getItem('lms-theme');if(t){document.documentElement.setAttribute('data-bs-theme',t);}}catch(e){}})();</script>
    <title>@hasSection('title')@yield('title') — @endif{{ $appName }}</title>
    <link rel="stylesheet" href="{{ asset('tabler/css/tabler.min.css') }}">
    <link rel="stylesheet" href="{{ asset('tabler/css/tabler-vendors.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/lms.css') }}?v={{ filemtime(public_path('css/lms.css')) }}">
    @if (strtolower($themeColor) !== '#206bc4')
    <style>
        :root, [data-bs-theme="light"], [data-bs-theme="dark"]{
            --v3-blue: {{ $themeColor }};
            --tblr-primary: {{ $themeColor }};
            --tblr-primary-rgb: {{ $themeColorRgb }};
            --tblr-primary-darken: color-mix(in srgb, {{ $themeColor }}, #000 12%);
        }
    </style>
    @endif
    @if (request()->routeIs('admin.*'))
        <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    @endif
    @stack('styles')
</head>
@php
    $user = auth()->user();
    $isAdminArea = request()->routeIs('admin.*') && $user?->isAdmin();
    $navHomeActive = request()->routeIs('dashboard*');
    $navCoursesActive = request()->routeIs('courses.*', 'materials.*', 'assignments.*', 'quizzes.*', 'submissions.*', 'grades.*', 'attendance.*', 'forum.*', 'announcements.*', 'syllabus.*', 'analytics.*', 'reports.*', 'grading.*');
    $navCalendarActive = request()->routeIs('calendar');
    $navActivitiesActive = request()->routeIs('activities.*');
    $navSearchActive = request()->routeIs('search');
    $navMoreActive = request()->routeIs('activities.*', 'notifications.*', 'profile.*', 'panduan', 'enrollments.join*', 'search');
@endphp
<body @class([
    'student-mobile-ui' => $user?->isMahasiswa(),
    'admin-ui' => request()->routeIs('admin.*'),
    'lms-has-bottom-nav' => ! $isAdminArea,
    'monitor-mode' => \App\Support\Monitoring::active(),
])>
<a href="#main-content" class="skip-link">Langsung ke konten</a>
<div id="nprogress"></div>
<div id="network-status" class="network-status d-none" role="status" aria-live="polite"><i class="ti ti-wifi-off me-1"></i><span>Anda offline — beberapa fitur tidak tersedia.</span></div>

@if ($isAdminArea)
    {{-- ===================== AREA ADMIN (mempertahankan navigasi admin khusus) ===================== --}}
    <div class="page">
        @if (config('demo.enabled'))
            <div class="bg-yellow-lt border-bottom text-center py-1 px-2 small d-print-none">
                <i class="ti ti-flask me-1"></i><strong>Mode Demo</strong> — Anda menjelajah aplikasi contoh. Perubahan bersifat sementara &amp; data direset berkala.
                <a href="#" class="ms-1 fw-bold" onclick="event.preventDefault();document.getElementById('demo-logout-form').submit();">Keluar / ganti peran</a>
                <form id="demo-logout-form" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
            </div>
        @endif

        @include('admin.partials.navigation')

        <div class="page-wrapper">
            @hasSection('page-title')
            <div class="page-header d-print-none">
                <div class="container-xl">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-sm">
                            @hasSection('breadcrumb')
                                <ol class="breadcrumb breadcrumb-arrows" aria-label="breadcrumbs">@yield('breadcrumb')</ol>
                            @endif
                            @hasSection('page-pretitle')
                                <div class="page-pretitle">Administrasi</div>
                            @endif
                            <h1 class="page-title">@yield('page-title')</h1>
                        </div>
                        <div class="col-12 col-sm-auto ms-sm-auto d-print-none">
                            @yield('page-actions')
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <main class="page-body" id="main-content" tabindex="-1">
                <div class="container-xl">
                    @include('partials.flash')
                    @yield('content')
                </div>
            </main>

            <footer class="footer footer-transparent d-print-none">
                <div class="container-xl">
                    <div class="row text-center align-items-center">
                        <div class="col-12 text-secondary small">
                            &copy; {{ date('Y') }} {{ $headerTitle }} — {{ $footerText }}
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>
@else
    {{-- ===================== UNIFIED SHELL: TOPBAR NAVIGATION + MOBILE BOTTOM NAV ===================== --}}
    <div class="lms-shell">
        {{-- Main Column --}}
        <div class="lms-main">
            @if (config('demo.enabled'))
                <div class="bg-yellow-lt border-bottom text-center py-1 px-2 small d-print-none">
                    <i class="ti ti-flask me-1"></i><strong>Mode Demo</strong> — Perubahan bersifat sementara &amp; data direset berkala.
                    <a href="#" class="ms-1 fw-bold" onclick="event.preventDefault();document.getElementById('demo-logout-form').submit();">Keluar / ganti peran</a>
                    <form id="demo-logout-form" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
                </div>
            @endif

            {{-- v3 Rounded White Topcard Header --}}
            <div class="v3-topcard-wrap d-print-none">
                <header class="v3-topcard">
                    {{-- Brand --}}
                    <a href="{{ route('dashboard') }}" class="lms-topbar__brand">
                        <img src="{{ $logoUrl }}" height="{{ min(28, $logoHeight) }}" alt="{{ $headerTitle }}" class="brand-logo {{ $hasLogoDark ? 'brand-logo-light' : '' }}" style="max-height:28px;width:auto;flex-shrink:0;">
                        @if ($hasLogoDark)
                            <img src="{{ $logoDarkUrl }}" height="{{ min(28, $logoHeight) }}" alt="{{ $headerTitle }}" class="brand-logo brand-logo-dark" style="max-height:28px;width:auto;flex-shrink:0;">
                        @endif
                        @unless ($hideHeaderTitle)
                            <span>{{ $headerTitle }}</span>
                        @endunless
                    </a>

                    {{-- Desktop: Horizontal Top Navigation (>= 992px) --}}
                    <nav class="lms-topnav d-none d-lg-flex" aria-label="Navigasi utama">
                        <a href="{{ route('dashboard') }}" class="lms-topnav__link {{ $navHomeActive ? 'active' : '' }}" @if ($navHomeActive) aria-current="page" @endif>
                            <x-icon name="layout-dashboard" :active="$navHomeActive" /><span>Dashboard</span>
                        </a>
                        <a href="{{ route('courses.index') }}" class="lms-topnav__link {{ $navCoursesActive ? 'active' : '' }}" @if ($navCoursesActive) aria-current="page" @endif>
                            <x-icon name="book-open" :active="$navCoursesActive" /><span>Kelas Saya</span>
                        </a>
                        <a href="{{ route('calendar') }}" class="lms-topnav__link {{ $navCalendarActive ? 'active' : '' }}" @if ($navCalendarActive) aria-current="page" @endif>
                            <x-icon name="calendar" :active="$navCalendarActive" /><span>Kalender</span>
                        </a>
                        @if ($user->isMahasiswa())
                            <a href="{{ route('activities.index') }}" class="lms-topnav__link {{ $navActivitiesActive ? 'active' : '' }}" @if ($navActivitiesActive) aria-current="page" @endif>
                                <x-icon name="list-checks" :active="$navActivitiesActive" /><span>Aktivitas</span>
                            </a>
                            <a href="{{ route('enrollments.join.show') }}" class="lms-topnav__link {{ request()->routeIs('enrollments.join*') ? 'active' : '' }}" @if (request()->routeIs('enrollments.join*')) aria-current="page" @endif>
                                <x-icon name="key" :active="request()->routeIs('enrollments.join*')" /><span>Gabung Kelas</span>
                            </a>
                        @endif
                        @if ($user->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="lms-topnav__link">
                                <x-icon name="shield-check" :active="false" /><span>Panel Admin</span>
                            </a>
                        @endif
                    </nav>

                    <div class="d-flex align-items-center gap-1 ms-auto">
                        {{-- Desktop: quick global search (>= 1200px) --}}
                        <form action="{{ route('search') }}" method="GET" class="lms-topbar__search d-none d-xl-block me-1">
                            <i class="ti ti-search lms-topbar__search-icon"></i>
                            <input type="search" id="lms-topbar-search-input" name="q" value="{{ request('q') }}" class="lms-topbar__search-input" placeholder="Cari kelas, materi, tugas…" aria-label="Pencarian global">
                            <kbd class="lms-topbar__search-kbd">/</kbd>
                        </form>

                        {{-- Search button shortcut (< 1200px) --}}
                        <a href="{{ route('search') }}" class="lms-topbar__btn d-xl-none" aria-label="Pencarian" title="Pencarian (/)">
                            <i class="ti ti-search"></i>
                        </a>

                        {{-- Theme toggle --}}
                        <button type="button" class="lms-topbar__btn hide-theme-dark" title="Mode gelap" aria-label="Aktifkan mode gelap" onclick="document.documentElement.setAttribute('data-bs-theme','dark');try{localStorage.setItem('lms-theme','dark');}catch(e){}">
                            <i class="ti ti-moon"></i>
                        </button>
                        <button type="button" class="lms-topbar__btn hide-theme-light" title="Mode terang" aria-label="Aktifkan mode terang" onclick="document.documentElement.setAttribute('data-bs-theme','light');try{localStorage.setItem('lms-theme','light');}catch(e){}">
                            <i class="ti ti-sun"></i>
                        </button>

                        {{-- Notification bell dropdown --}}
                        <div class="dropdown">
                            <button type="button" class="lms-topbar__btn border-0" data-bs-toggle="dropdown" aria-label="Notifikasi">
                                <i class="ti ti-bell"></i>
                                <span id="nav-bell-badge"
                                      data-count-url="{{ route('notifications.count') }}"
                                      @class([
                                          'badge bg-red text-white position-absolute rounded-pill',
                                          'd-none' => ($navUnreadCount ?? 0) < 1,
                                      ])
                                      style="top:2px;right:2px;font-size:.58rem;padding:.18em .4em;">{{ ($navUnreadCount ?? 0) > 9 ? '9+' : ($navUnreadCount ?? 0) }}</span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end dropdown-menu-card" style="width:min(340px, 92vw);">
                                <div class="card border-0 shadow-none">
                                    <div class="card-header d-flex align-items-center py-2 px-3">
                                        <h3 class="card-title fs-4 mb-0">Notifikasi</h3>
                                        @if (($navUnreadCount ?? 0) > 0)
                                            <form method="POST" action="{{ route('notifications.readAll') }}" class="ms-auto">
                                                @csrf
                                                <button class="btn btn-sm btn-link p-0">Tandai dibaca</button>
                                            </form>
                                        @endif
                                    </div>
                                    <div class="list-group list-group-flush" style="max-height:320px;overflow:auto;">
                                        @forelse ($navNotifications ?? [] as $n)
                                            <a href="{{ route('notifications.read', $n) }}" class="list-group-item list-group-item-action py-2 px-3 {{ $n->isUnread() ? '' : 'text-secondary' }}">
                                                <div class="d-flex align-items-start gap-2">
                                                    @if ($n->isUnread())<span class="status-dot status-dot-animated bg-red mt-2 flex-shrink-0"></span>@endif
                                                    <div class="min-w-0">
                                                        <div class="fw-semibold small">{{ $n->title }}</div>
                                                        @if ($n->message)<div class="small text-secondary line-clamp-2">{{ $n->message }}</div>@endif
                                                        <div class="text-secondary" style="font-size:.7rem;">{{ $n->created_at->diffForHumans() }}</div>
                                                    </div>
                                                </div>
                                            </a>
                                        @empty
                                            <div class="list-group-item text-secondary text-center py-4 small">Belum ada notifikasi.</div>
                                        @endforelse
                                    </div>
                                    <div class="card-footer text-center p-2">
                                        <a href="{{ route('notifications.index') }}" class="btn btn-sm w-100">Lihat semua notifikasi</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- User dropdown (desktop) --}}
                        <div class="dropdown d-none d-lg-block">
                            <a href="#" class="lms-topbar__btn border-0 p-0 rounded-circle overflow-hidden" data-bs-toggle="dropdown" aria-label="Buka menu pengguna">
                                <span class="avatar avatar-sm rounded-circle bg-primary-lt" @if ($user->avatarUrl()) style="background-image:url('{{ $user->avatarUrl() }}')" @endif>@unless ($user->avatarUrl()){{ $user->initial() }}@endunless</span>
                            </a>
                            <div class="dropdown-menu dropdown-menu-end">
                                <div class="dropdown-header d-flex align-items-center gap-2 py-2">
                                    <x-avatar :name="$user->name" :url="$user->avatarUrl()" />
                                    <div class="text-truncate">
                                        <div class="fw-bold text-truncate" style="max-width:160px">{{ $user->name }}</div>
                                        <div class="small text-secondary text-capitalize">{{ $user->role }}</div>
                                    </div>
                                </div>
                                <div class="dropdown-divider"></div>
                                @if ($user->isAdmin())
                                    <a href="{{ route('admin.dashboard') }}" class="dropdown-item"><i class="ti ti-shield-check me-2"></i>Panel Admin</a>
                                    <a href="{{ route('admin.settings.edit') }}" class="dropdown-item"><i class="ti ti-settings me-2"></i>Pengaturan</a>
                                    <div class="dropdown-divider"></div>
                                @endif
                                <a href="{{ route('profile.edit') }}" class="dropdown-item"><i class="ti ti-user me-2"></i>Profil & Kata Sandi</a>
                                <a href="{{ route('panduan') }}" class="dropdown-item"><i class="ti ti-help-circle me-2"></i>Panduan</a>
                                <div class="dropdown-divider"></div>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-danger"><i class="ti ti-logout me-2"></i>Keluar</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>
            </div>

            {{-- Page Header & Main Content --}}
            <div class="page-wrapper flex-fill">
                @hasSection('page-title')
                <div class="page-header d-print-none">
                    <div class="container-xl">
                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-sm">
                                @hasSection('breadcrumb')
                                    <ol class="breadcrumb breadcrumb-arrows mb-1 small" aria-label="breadcrumbs">@yield('breadcrumb')</ol>
                                @else
                                    @hasSection('page-pretitle')
                                        <div class="page-pretitle">@yield('page-pretitle')</div>
                                    @endif
                                @endif
                                <h1 class="page-title">@yield('page-title')</h1>
                            </div>
                            <div class="col-12 col-sm-auto ms-sm-auto d-print-none">
                                @yield('page-actions')
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <main class="page-body" id="main-content" tabindex="-1">
                    <div class="container-xl">
                        @include('partials.flash')
                        @if (\App\Support\Monitoring::active())
                            <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mb-3" role="status">
                                <i class="ti ti-eye fs-2"></i>
                                <div class="me-auto">
                                    <div class="fw-bold">Mode pantau admin</div>
                                    <div class="small">Anda melihat kelas milik dosen lain. Semua isi hanya bisa dilihat, tidak bisa diubah.</div>
                                </div>
                                <a href="{{ route('admin.courses.index') }}" class="btn btn-sm"><i class="ti ti-arrow-left me-1"></i>Semua kelas</a>
                            </div>
                        @endif
                        @yield('content')
                    </div>
                </main>

                <footer class="footer footer-transparent d-print-none mt-auto">
                    <div class="container-xl">
                        <div class="row text-center align-items-center">
                            <div class="col-12 text-secondary small">
                                &copy; {{ date('Y') }} {{ $headerTitle }} — {{ $footerText }}
                            </div>
                        </div>
                    </div>
                </footer>
            </div>
        </div>
    </div>

    {{-- ===================== MOBILE BOTTOM NAVIGATION BAR (SEMUA PERAN) ===================== --}}
    <nav class="mobile-bottom-nav d-print-none" aria-label="Navigasi utama mobile">
        <a href="{{ route('dashboard') }}" class="mobile-bottom-nav__item {{ $navHomeActive ? 'active' : '' }}" aria-current="{{ $navHomeActive ? 'page' : 'false' }}">
            <x-icon name="home" :active="$navHomeActive" /><span>Beranda</span>
        </a>
        <a href="{{ route('courses.index') }}" class="mobile-bottom-nav__item {{ $navCoursesActive ? 'active' : '' }}" aria-current="{{ $navCoursesActive ? 'page' : 'false' }}">
            <x-icon name="book-open" :active="$navCoursesActive" /><span>Kelas</span>
        </a>
        <a href="{{ route('calendar') }}" class="mobile-bottom-nav__item {{ $navCalendarActive ? 'active' : '' }}" aria-current="{{ $navCalendarActive ? 'page' : 'false' }}">
            <x-icon name="calendar" :active="$navCalendarActive" /><span>Kalender</span>
        </a>
        @php($mobileUnread = $navUnreadCount ?? 0)
        <button class="mobile-bottom-nav__item {{ $navMoreActive ? 'active' : '' }}" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobile-more-menu" aria-controls="mobile-more-menu" aria-current="{{ $navMoreActive ? 'page' : 'false' }}">
            <x-icon name="menu" :active="$navMoreActive" /><span>Lainnya</span>
            <span class="mobile-bottom-nav__badge {{ $mobileUnread ? '' : 'd-none' }}">{{ $mobileUnread > 99 ? '99+' : $mobileUnread }}</span>
        </button>
    </nav>

    <div class="offcanvas offcanvas-bottom mobile-more-sheet d-print-none" tabindex="-1" id="mobile-more-menu" aria-labelledby="mobile-more-title">
        <div class="offcanvas-header">
            <div>
                <div class="text-secondary small text-capitalize">Menu {{ $user->role }}</div>
                <h2 class="offcanvas-title fs-3 fw-bold" id="mobile-more-title">Lainnya</h2>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
        </div>
        <div class="offcanvas-body pt-2 pb-4">
            <div class="mobile-more-profile">
                <x-avatar :name="$user->name" :url="$user->avatarUrl()" size="md" />
                <div class="min-w-0">
                    <div class="fw-bold text-truncate">{{ $user->name }}</div>
                    <div class="small text-secondary text-truncate">{{ $user->nim_nip ?: ucfirst($user->role) }}</div>
                </div>
            </div>

            <div class="mobile-more-section-title">Akademik</div>
            <div class="mobile-more-grid">
                @if ($user->isMahasiswa())
                    <a href="{{ route('activities.index') }}" class="mobile-more-link"><i class="ti ti-list-check"></i><span>Aktivitas</span></a>
                    <a href="{{ route('enrollments.join.show') }}" class="mobile-more-link"><i class="ti ti-key"></i><span>Gabung Kelas</span></a>
                @else
                    <a href="{{ route('courses.create') }}" class="mobile-more-link"><i class="ti ti-plus"></i><span>Buat Kelas</span></a>
                    <a href="{{ route('courses.trash') }}" class="mobile-more-link"><i class="ti ti-trash"></i><span>Tong Sampah</span></a>
                @endif
                <a href="{{ route('notifications.index') }}" class="mobile-more-link position-relative">
                    <i class="ti ti-bell"></i><span>Notifikasi</span>
                    @if ($mobileUnread)<span class="badge bg-red text-white position-absolute top-0 end-0 m-2">{{ $mobileUnread }}</span>@endif
                </a>
                <a href="{{ route('search') }}" class="mobile-more-link"><i class="ti ti-search"></i><span>Pencarian</span></a>
                @if ($user->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="mobile-more-link"><i class="ti ti-layout-dashboard"></i><span>Panel Admin</span></a>
                @endif
            </div>

            <div class="mobile-more-section-title">Akun &amp; Bantuan</div>
            <div class="mobile-more-grid">
                <a href="{{ route('profile.edit') }}" class="mobile-more-link"><i class="ti ti-user"></i><span>Profil</span></a>
                <a href="{{ route('panduan') }}" class="mobile-more-link"><i class="ti ti-help-circle"></i><span>Panduan</span></a>
                <button type="button" class="mobile-more-link hide-theme-dark" onclick="document.documentElement.setAttribute('data-bs-theme','dark');try{localStorage.setItem('lms-theme','dark');}catch(e){}"><i class="ti ti-moon"></i><span>Mode Gelap</span></button>
                <button type="button" class="mobile-more-link hide-theme-light" onclick="document.documentElement.setAttribute('data-bs-theme','light');try{localStorage.setItem('lms-theme','light');}catch(e){}"><i class="ti ti-sun"></i><span>Mode Terang</span></button>
                <button type="button" id="install-app" class="mobile-more-link d-none"><i class="ti ti-device-mobile-down"></i><span>Instal App</span></button>
            </div>

            <button type="submit" form="mobile-logout-form" class="mobile-more-logout"><i class="ti ti-logout"></i><span>Keluar dari akun</span></button>
            <form id="mobile-logout-form" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
        </div>
    </div>
@endif

{{-- Toast container (untuk flash message) --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1090;">
    @if (session('status'))
        <div class="toast align-items-center border-0 shadow" role="alert" data-bs-delay="4000">
            <div class="d-flex">
                <div class="toast-body"><i class="ti ti-circle-check text-green me-1"></i>{{ session('status') }}</div>
                <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    @endif
    @if (session('error'))
        <div class="toast align-items-center border-0 shadow" role="alert" data-bs-delay="6000">
            <div class="d-flex">
                <div class="toast-body"><i class="ti ti-alert-triangle text-red me-1"></i>{{ session('error') }}</div>
                <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    @endif
</div>

{{-- Modal konfirmasi global (dipicu form ber-atribut data-confirm) --}}
<div class="modal modal-blur fade" id="confirm-modal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle text-danger" style="font-size:2.5rem;"></i>
                <h3 class="mt-2 mb-1">Konfirmasi</h3>
                <div class="text-secondary" id="confirm-modal-text">Yakin melakukan tindakan ini?</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link link-secondary me-auto" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger" id="confirm-modal-ok">Ya, lanjutkan</button>
            </div>
        </div>
    </div>
</div>

{{-- Command Palette Global (Ctrl+K / '/') --}}
<div class="modal modal-blur fade" id="command-palette-modal" tabindex="-1" aria-label="Command Palette">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content overflow-hidden">
            <div class="modal-header py-2 px-3 border-bottom">
                <i class="ti ti-search text-secondary me-2"></i>
                <input type="search" id="cmd-palette-input" class="form-control border-0 shadow-none bg-transparent px-0"
                       placeholder="Cari kelas, tugas, materi, atau pilih aksi cepat…"
                       data-quick-url="{{ route('search.quick') }}"
                       data-search-url="{{ route('search') }}"
                       autocomplete="off">
                <kbd class="ms-2 small text-secondary d-none d-sm-inline">Esc</kbd>
            </div>
            <div class="modal-body p-0" style="max-height:360px;overflow-y:auto;">
                <div id="cmd-palette-results" class="list-group list-group-flush"></div>
                <div id="cmd-palette-actions" class="list-group list-group-flush">
                    <div class="list-group-item py-1 px-3 small text-secondary fw-semibold bg-body-tertiary">Aksi Cepat</div>
                    <a href="{{ route('courses.index') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                        <span><i class="ti ti-book me-2 text-primary"></i>Buka Kelas Saya</span><span class="small text-secondary">Navigasi</span>
                    </a>
                    <a href="{{ route('calendar') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                        <span><i class="ti ti-calendar me-2 text-primary"></i>Buka Kalender Jadwal</span><span class="small text-secondary">Navigasi</span>
                    </a>
                    @if ($user?->isDosen())
                        <a href="{{ route('courses.create') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="ti ti-plus me-2 text-primary"></i>Buat Kelas Baru</span><span class="small text-secondary">Aksi</span>
                        </a>
                    @elseif ($user?->isMahasiswa())
                        <a href="{{ route('activities.index') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="ti ti-checklist me-2 text-primary"></i>Pusat Aktivitas &amp; Tugas</span><span class="small text-secondary">Navigasi</span>
                        </a>
                        <a href="{{ route('enrollments.join.show') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="ti ti-key me-2 text-primary"></i>Gabung Kelas</span><span class="small text-secondary">Aksi</span>
                        </a>
                    @endif
                    @if ($user?->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="ti ti-shield-check me-2 text-primary"></i>Panel Admin</span><span class="small text-secondary">Admin</span>
                        </a>
                        <a href="{{ route('admin.ai.edit') }}" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                            <span><i class="ti ti-sparkles me-2 text-primary"></i>Pengaturan Integrasi AI</span><span class="small text-secondary">Admin</span>
                        </a>
                    @endif
                    <button type="button" id="cmd-palette-toggle-theme" class="list-group-item list-group-item-action cmd-palette-item d-flex align-items-center justify-content-between py-2 px-3">
                        <span><i class="ti ti-moon me-2 text-primary"></i>Ganti Tema (Terang / Gelap)</span><span class="small text-secondary">Preferensi</span>
                    </button>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 small text-secondary justify-content-between">
                <span><kbd>↑</kbd><kbd>↓</kbd> pilih · <kbd>Enter</kbd> buka</span>
                <a href="{{ route('search') }}" id="cmd-palette-all-link" class="text-primary text-decoration-none">Pencarian lengkap →</a>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('tabler/js/tabler.min.js') }}" defer></script>
<script src="{{ asset('js/alpine.min.js') }}" defer></script>
<script src="{{ asset('js/lms.js') }}?v={{ filemtime(public_path('js/lms.js')) }}" defer></script>
@stack('scripts')
@if (\App\Support\Monitoring::active())
<script>
// Mode pantau admin: kunci semua kontrol ubah di area halaman (server tetap menolak aksi tulis).
(function () {
    function isWrite(form) { return (form.getAttribute('method') || 'get').toLowerCase() !== 'get'; }
    function hide(el) { el.classList.add('d-none'); el.setAttribute('aria-hidden', 'true'); }
    document.querySelectorAll('.page-header, .page-body').forEach(function (root) {
        root.querySelectorAll('form').forEach(function (form) {
            if (!isWrite(form)) return;
            form.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); }, true);
            form.querySelectorAll('input:not([type=hidden]), select, textarea').forEach(function (el) { el.disabled = true; });
            form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(hide);
            if (form.id) document.querySelectorAll('[form="' + form.id + '"]').forEach(hide);
        });
        root.querySelectorAll('[data-bs-toggle="modal"]').forEach(function (toggle) {
            var target = toggle.getAttribute('data-bs-target') || toggle.getAttribute('href');
            var modal = target && target.charAt(0) === '#' ? document.querySelector(target) : null;
            var content = modal ? modal.querySelector('.modal-content') : null;
            if (content && content.tagName === 'FORM' && isWrite(content)) hide(toggle);
        });
        root.querySelectorAll('a[href]').forEach(function (a) {
            if (/\/(edit|create)(\?|$)|\/courses-(create|trash)/.test(a.getAttribute('href'))) hide(a);
        });
    });
})();
</script>
@endif
</body>
</html>
