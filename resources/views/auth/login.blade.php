@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
@if (config('demo.enabled'))
    {{-- ============ MODE DEMO: penjelasan + pilihan peran ============ --}}
    <div class="card card-md">
        <div class="card-body">
            <h2 class="h2 text-center mb-2">Demo Aplikasi</h2>
            <p class="text-secondary text-center mb-3">
                Ini versi demo <strong>{{ $appName }}</strong>. Coba semua fitur tanpa perlu akun —
                cukup pilih peran di bawah untuk langsung masuk. Seluruh data hanya contoh dan
                direset otomatis secara berkala.
            </p>

            <div class="hr-text">Masuk sebagai</div>

            <div class="row g-2">
                <div class="col-12 col-sm-6">
                    <form method="POST" action="{{ route('demo.login', 'dosen') }}">
                        @csrf
                        <button type="submit" class="btn w-100">
                            <i class="ti ti-school me-2"></i>Login Dosen
                        </button>
                    </form>
                </div>
                <div class="col-12 col-sm-6">
                    <form method="POST" action="{{ route('demo.login', 'mahasiswa') }}">
                        @csrf
                        <button type="submit" class="btn w-100">
                            <i class="ti ti-user me-2"></i>Login Mahasiswa
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@else
    {{-- ============ LOGIN NORMAL ============ --}}
    <form class="card card-md lms-auth-card" method="POST" action="{{ route('login') }}" autocomplete="off">
        @csrf
        <div class="card-body">
            <h2 class="h2 text-center mb-4">Masuk ke akun Anda</h2>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <i class="ti ti-alert-triangle me-1"></i>{{ $errors->first() }}
                </div>
            @endif

            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" name="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       placeholder="nama@unm.ac.id" required autofocus>
            </div>

            <div class="mb-3">
                <label class="form-label">Kata Sandi</label>
                <div class="position-relative">
                    <input type="password" name="password" id="password"
                           class="form-control @error('password') is-invalid @enderror"
                           placeholder="Kata sandi" required style="padding-right:2.75rem">
                    <button type="button" title="Tampilkan / sembunyikan kata sandi"
                       aria-label="Tampilkan kata sandi" aria-pressed="false"
                       class="btn btn-link position-absolute top-50 end-0 translate-middle-y me-1 p-1 link-secondary lh-1"
                       onclick="var i=document.getElementById('password'),s=this.querySelector('[data-eye-show]'),h=this.querySelector('[data-eye-hide]');var show=i.type==='password';i.type=show?'text':'password';s.classList.toggle('d-none',show);h.classList.toggle('d-none',!show);this.setAttribute('aria-pressed',show?'true':'false');this.setAttribute('aria-label',show?'Sembunyikan kata sandi':'Tampilkan kata sandi');">
                        <span data-eye-show><x-icon name="eye" :size="18" /></span>
                        <span data-eye-hide class="d-none"><x-icon name="eye-off" :size="18" /></span>
                    </button>
                </div>
            </div>

            <div class="form-footer">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="ti ti-login me-1"></i>Masuk
                </button>
            </div>
        </div>
        <div class="card-footer text-center text-secondary">
            <div class="mb-2">Belum punya akun?</div>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="{{ route('register') }}" class="btn btn-outline-primary">Daftar Mahasiswa</a>
                <a href="{{ route('register.lecturer') }}" class="btn btn-outline-primary">Daftar Dosen</a>
            </div>
        </div>
    </form>
@endif
@endsection
