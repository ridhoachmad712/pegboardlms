@extends('layouts.app')

@section('title', 'Absensi Pertemuan ' . $meeting->number)
@section('page-pretitle', $meeting->course->name)
@section('page-title', 'Absensi — Pertemuan ' . $meeting->number)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas Saya</a></li>
    <li class="breadcrumb-item"><a href="{{ route('courses.show', $meeting->course) }}">{{ $meeting->course->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('attendance.index', $meeting->course) }}">Kehadiran</a></li>
    <li class="breadcrumb-item active" aria-current="page">Pertemuan {{ $meeting->number }}</li>
@endsection

@section('page-actions')
    <a href="{{ route('attendance.index', $meeting->course) }}" class="btn"><i class="ti ti-table me-1"></i>Rekap Kehadiran</a>
@endsection

@section('content')
{{-- Status jadwal absensi otomatis (dibungkus 1 div: .alert Tabler = flex-row) --}}
@php($aOpen = $meeting->attendOpensAt())
@php($aClose = $meeting->attendClosesAt())
@if ($aOpen && $aClose)
    <div class="alert {{ $meeting->scheduledOpen() ? 'alert-success' : 'alert-info' }} mb-3">
        <div>
            <i class="ti ti-calendar-clock me-1"></i>
            @if ($meeting->scheduledOpen())
                <strong>Absensi terbuka otomatis</strong> sesuai jadwal —
            @else
                <strong>Jadwal absensi otomatis:</strong>
            @endif
            {{ $aOpen->translatedFormat('d M Y H:i') }} s/d {{ $aClose->translatedFormat('d M Y H:i') }}.
            <span class="d-block small mt-1 text-secondary">Ubah jadwalnya lewat <em>Edit Pertemuan</em>. Anda tetap bisa membuka/menutup manual di bawah.</span>
        </div>
    </div>
@endif
<div class="row row-cards">
    {{-- Kontrol presensi --}}
    @if ($meeting->isMandiri())
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="ti ti-device-laptop me-1"></i>Swa-presensi (Mandiri)</h3></div>
            <div class="card-body text-center">
                @if ($token)
                    <div class="mb-2"><span class="badge bg-green-lt">Dibuka</span></div>
                    <div class="text-secondary small mb-3">Mahasiswa bisa menandai hadir sampai<br><strong>{{ $token->expires_at->translatedFormat('d M Y, H:i') }}</strong></div>
                    <div class="d-flex gap-2 justify-content-center">
                        <form method="POST" action="{{ route('attendance.start', $meeting) }}">
                            @csrf <input type="hidden" name="days" value="7">
                            <button class="btn btn-sm"><i class="ti ti-refresh me-1"></i>Perpanjang 7 hari</button>
                        </form>
                        <form method="POST" action="{{ route('attendance.close', $meeting) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger"><i class="ti ti-lock me-1"></i>Tutup</button>
                        </form>
                    </div>
                @else
                    <x-empty-state icon="ti-device-laptop" title="Presensi belum dibuka" description="Buka jendela agar mahasiswa bisa menandai kehadiran mandiri." />
                    <form method="POST" action="{{ route('attendance.start', $meeting) }}">
                        @csrf
                        <div class="input-group mb-2 mx-auto" style="max-width:240px">
                            <span class="input-group-text">Buka</span>
                            <input type="number" name="days" class="form-control text-center" value="7" min="1" max="60">
                            <span class="input-group-text">hari</span>
                        </div>
                        <button class="btn btn-primary w-100"><i class="ti ti-player-play me-1"></i>Buka Presensi</button>
                    </form>
                @endif
                <div class="text-secondary small mt-3">Mahasiswa menandai hadir dari halaman <strong>kelas</strong> (pada pertemuan ini).</div>
            </div>
        </div>
    </div>
    @else
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <h3 class="card-title mb-0">QR Absensi</h3>
                <span class="badge bg-green-lt ms-auto num" title="Kehadiran tercatat">
                    <span data-live-hadir>{{ $attendances->where('status', 'hadir')->count() }}</span> / {{ $students->count() }} hadir
                </span>
            </div>
            <div class="card-body text-center">
                @if ($token && $qr)
                    <div class="lms-qr-frame">
                        <img src="{{ $qr }}" alt="QR Absensi" class="img-fluid d-block" style="max-width:250px">
                    </div>
                    <div class="mt-3">
                        <span class="badge bg-green-lt">Aktif</span>
                        <div class="text-secondary small mt-1">Berlaku sampai {{ $token->expires_at->translatedFormat('H:i') }}
                            (<span data-qr-countdown="{{ max(0, (int) now()->diffInSeconds($token->expires_at, false)) }}">—</span>)
                        </div>
                        @if ($token->code)
                            <div class="mt-3">
                                <div class="text-secondary small mb-1">Kode absen (bila QR gagal dipindai)</div>
                                <div class="d-flex align-items-center justify-content-center gap-2">
                                    <span class="display-6 fw-bold font-monospace" style="letter-spacing:.2em">{{ $token->code }}</span>
                                    <button type="button" class="btn btn-icon btn-sm" title="Salin kode" aria-label="Salin kode"
                                            onclick="window.lmsCopy(this, '{{ $token->code }}')">
                                        <span data-copy-idle><x-icon name="copy" /></span>
                                        <span data-copy-done class="d-none text-green"><x-icon name="check" /></span>
                                    </button>
                                </div>
                                <small class="text-secondary">Mahasiswa memasukkannya di menu Absensi kelas.</small>
                            </div>
                        @endif
                        <div class="input-group mt-2">
                            <input type="text" class="form-control form-control-sm" value="{{ route('attendance.attend', $token->token) }}" readonly onclick="this.select()">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="button" class="btn btn-primary btn-sm flex-fill" id="btn-qr-projector">
                            <i class="ti ti-external-link me-1"></i>Mode Proyektor
                        </button>
                        <form method="POST" action="{{ route('attendance.start', $meeting) }}" class="flex-fill">
                            @csrf
                            <button class="btn btn-sm w-100"><i class="ti ti-refresh me-1"></i>QR Baru</button>
                        </form>
                        <form method="POST" action="{{ route('attendance.close', $meeting) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger"><i class="ti ti-lock me-1"></i>Tutup Sesi</button>
                        </form>
                    </div>
                @else
                    <x-empty-state icon="ti-qrcode" title="Belum ada sesi aktif" description="Mulai absensi untuk menampilkan QR yang dipindai mahasiswa." />
                    <form method="POST" action="{{ route('attendance.start', $meeting) }}">
                        @csrf
                        <button class="btn btn-primary w-100"><i class="ti ti-player-play me-1"></i>Mulai Absensi</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- Edit manual 1-klik (H / I / S / A) + cari + isi massal --}}
    <div class="col-lg-7">
        <form class="card" method="POST" action="{{ route('attendance.update', $meeting) }}" id="attendance-manual-form" data-warn-unsaved>
            @csrf
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0">Daftar Hadir ({{ $students->count() }})</h3>
                <div class="ms-md-auto d-flex flex-wrap align-items-center gap-1">
                    <button type="button" class="btn btn-sm" id="btn-fill-hadir" title="Tandai semua yang masih kosong sebagai Hadir">Kosong → Hadir</button>
                    <button type="button" class="btn btn-sm" id="btn-fill-alpa" title="Tandai semua yang masih kosong sebagai Alpa">Kosong → Alpa</button>
                    <button class="btn btn-sm btn-primary" data-loading="Menyimpan…">Simpan</button>
                </div>
            </div>
            @if ($students->isNotEmpty())
                <div class="card-body py-2 border-bottom d-flex flex-wrap align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm" style="max-width:220px" placeholder="Cari mahasiswa…" data-table-search="#tbl-attendance" aria-label="Cari mahasiswa">
                    <div class="small text-secondary ms-auto">H = Hadir · I = Izin · S = Sakit · A = Alpa</div>
                </div>
            @endif
            <div class="table-responsive">
                <table id="tbl-attendance" class="table table-vcenter card-table">
                    <thead><tr><th>Mahasiswa</th><th>Metode</th><th class="text-end">Status (1-klik)</th></tr></thead>
                    <tbody>
                        @foreach ($students as $s)
                            @php($att = $attendances[$s->id] ?? null)
                            <tr data-student-id="{{ $s->id }}">
                                <td>{{ $s->name }}<div class="small text-secondary">{{ $s->nim_nip }}</div></td>
                                <td data-method-cell>@if ($att)<span class="badge bg-{{ ['qr' => 'green', 'mandiri' => 'azure'][$att->method] ?? 'secondary' }}-lt">{{ ['qr' => 'QR', 'mandiri' => 'Mandiri', 'manual' => 'Manual'][$att->method] ?? strtoupper($att->method) }}</span>@else<span class="text-secondary">—</span>@endif</td>
                                <td class="text-end">
                                    <div class="att-seg" role="radiogroup" aria-label="Status {{ $s->name }}">
                                        @foreach (['hadir' => 'H', 'izin' => 'I', 'sakit' => 'S', 'alpa' => 'A'] as $val => $abbr)
                                            @php($inputId = "att-{$s->id}-{$val}")
                                            <input type="radio" class="att-seg-input" id="{{ $inputId }}" name="statuses[{{ $s->id }}]" value="{{ $val }}" @checked($att && $att->status === $val)>
                                            <label class="att-seg-label" for="{{ $inputId }}" title="{{ ucfirst($val) }}">{{ $abbr }}</label>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary" data-loading="Menyimpan…">Simpan Perubahan</button></div>
        </form>
    </div>
</div>

@if (! $meeting->isMandiri() && $token && $qr)
    <div id="qr-projector-overlay" class="qr-projector-overlay d-none" role="dialog" aria-modal="true" aria-label="Mode Proyektor QR Absensi">
        <button type="button" class="btn position-fixed" style="top:1rem;right:1rem;" id="btn-qr-projector-close">
            <i class="ti ti-circle-x me-1"></i>Tutup (Esc)
        </button>
        <div class="text-secondary small fw-semibold text-uppercase mb-1">{{ $meeting->course->name }}</div>
        <h2 class="h2 mb-3">Pertemuan {{ $meeting->number }} — {{ $meeting->topic }}</h2>
        <div class="lms-qr-frame mb-3">
            <img src="{{ $qr }}" alt="QR Absensi Proyektor">
        </div>
        @if ($token->code)
            <div class="text-secondary small">Kode absen manual</div>
            <div class="display-4 fw-bold font-monospace text-primary mb-2" style="letter-spacing:.22em">{{ $token->code }}</div>
        @endif
        <div class="d-flex flex-wrap align-items-center justify-content-center gap-3 mt-1">
            <span class="badge bg-green-lt fs-4 px-3 py-2 num">
                <span data-live-hadir>{{ $attendances->where('status', 'hadir')->count() }}</span> / {{ $students->count() }} sudah hadir
            </span>
            <span class="badge bg-blue-lt fs-4 px-3 py-2 num">
                Berakhir dalam <span data-qr-countdown="{{ max(0, (int) now()->diffInSeconds($token->expires_at, false)) }}">—</span>
            </span>
        </div>
    </div>
@endif

@endsection

@push('scripts')
<script>
(function () {
    // Hitung mundur QR di kartu utama & overlay proyektor
    document.querySelectorAll('[data-qr-countdown]').forEach(function (el) {
        var s = parseInt(el.getAttribute('data-qr-countdown'), 10) || 0;
        function render() {
            el.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
            if (s > 0) s--;
        }
        render();
        setInterval(render, 1000);
    });

    // Mode Proyektor (layar penuh + Esc untuk keluar)
    var overlay = document.getElementById('qr-projector-overlay');
    var openBtn = document.getElementById('btn-qr-projector');
    var closeBtn = document.getElementById('btn-qr-projector-close');
    if (overlay && openBtn && closeBtn) {
        function closeOverlay() { overlay.classList.add('d-none'); }
        openBtn.addEventListener('click', function () { overlay.classList.remove('d-none'); });
        closeBtn.addEventListener('click', closeOverlay);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !overlay.classList.contains('d-none')) closeOverlay();
        });
    }

    // Tandai massal baris kosong -> Hadir / Alpa
    function fillEmpty(targetVal) {
        document.querySelectorAll('#tbl-attendance tbody tr[data-student-id]').forEach(function (tr) {
            var checked = tr.querySelector('input[type="radio"]:checked');
            if (checked) return;
            var radio = tr.querySelector('input[type="radio"][value="' + targetVal + '"]');
            if (radio) {
                radio.checked = true;
                radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    }
    var fillHadir = document.getElementById('btn-fill-hadir');
    var fillAlpa = document.getElementById('btn-fill-alpa');
    if (fillHadir) fillHadir.addEventListener('click', function () { fillEmpty('hadir'); });
    if (fillAlpa) fillAlpa.addEventListener('click', function () { fillEmpty('alpa'); });

    // Live polling kehadiran tiap 4 detik selama sesi masih terbuka
    @if ($token)
    var liveUrl = @json(route('attendance.live', $meeting));
    var form = document.getElementById('attendance-manual-form');
    var touchedUsers = {};
    if (form) {
        form.addEventListener('change', function (e) {
            var m = (e.target.name || '').match(/^statuses\[(\d+)\]$/);
            if (m) touchedUsers[m[1]] = true;
        });
    }
    var methodBadges = {
        qr: '<span class="badge bg-green-lt">QR</span>',
        mandiri: '<span class="badge bg-azure-lt">Mandiri</span>',
        manual: '<span class="badge bg-secondary-lt">Manual</span>'
    };
    setInterval(function () {
        if (document.hidden) return;
        fetch(liveUrl, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                document.querySelectorAll('[data-live-hadir]').forEach(function (el) {
                    el.textContent = d.hadir;
                });
                (d.records || []).forEach(function (rec) {
                    var tr = document.querySelector('#tbl-attendance tr[data-student-id="' + rec.user_id + '"]');
                    if (!tr) return;
                    var mc = tr.querySelector('[data-method-cell]');
                    if (mc && methodBadges[rec.method]) mc.innerHTML = methodBadges[rec.method];
                    if (!touchedUsers[String(rec.user_id)]) {
                        var radio = tr.querySelector('input[type="radio"][value="' + rec.status + '"]');
                        if (radio) radio.checked = true;
                    }
                });
            })
            .catch(function () {});
    }, 4000);
    @endif
})();
</script>
@endpush
