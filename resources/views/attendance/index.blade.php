@extends('layouts.app')

@section('title', 'Kehadiran')

@section('hero-actions')
    @if ($isDosen)
        <div class="dropdown">
            <button class="btn btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <i class="ti ti-download me-1"></i>Ekspor
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a href="{{ route('export.absensi.excel', $course) }}" class="dropdown-item"><i class="ti ti-file-spreadsheet me-2"></i>Unduh Excel (.xlsx)</a>
                <a href="{{ route('export.absensi.pdf', $course) }}" class="dropdown-item"><i class="ti ti-file-type-pdf me-2"></i>Unduh PDF</a>
            </div>
        </div>
    @endif
@endsection

@section('content')
@include('courses._hero')

@php($letter = ['hadir'=>['H','green'],'izin'=>['I','azure'],'sakit'=>['S','yellow'],'alpa'=>['A','red']])

@if ($grid['meetings']->isEmpty())
    <div class="card"><div class="card-body">
        <x-empty-state icon="ti-calendar-off" title="Belum ada pertemuan"
            :description="$isDosen ? 'Absensi mengikuti pertemuan. Tambahkan pertemuan dulu di tab Materi.' : 'Dosen belum membuat pertemuan.'">
            @if ($isDosen)
                <a href="{{ route('courses.show', $course) }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Tambah Pertemuan</a>
            @endif
        </x-empty-state>
    </div></div>
@elseif ($isDosen)
    @php($canEdit = ! $course->isCompleted() && ! \App\Support\Monitoring::active())
    {{-- Pintasan buka sesi absensi cepat (nyaman di HP tanpa geser tabel lebar) --}}
    <div class="d-md-none mb-3">
        <div class="small text-secondary mb-2">Buka sesi absensi per pertemuan:</div>
        <div class="lms-meeting-chips">
            @foreach ($grid['meetings'] as $m)
                <a href="{{ route('attendance.session', $m) }}" class="btn btn-sm btn-outline-primary rounded-pill">
                    <i class="ti ti-qrcode me-1"></i>P{{ $m->number }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0">Mahasiswa × Pertemuan</h3>
            <span class="badge bg-secondary-lt rounded-pill num"><span id="att-sessions-count">{{ $grid['sessions'] }}</span> sesi</span>
            @if ($canEdit)
                <span id="att-save-state" class="small text-secondary ms-md-auto" aria-live="polite">
                    Klik sel untuk absen langsung · klik <strong>P1/P2</strong> untuk aksi kolom/QR
                </span>
            @else
                <div class="ms-md-auto small text-secondary">H=Hadir · I=Izin · S=Sakit · A=Alpa · klik <strong>P1/P2</strong> untuk buka sesi</div>
            @endif
        </div>
        @if ($grid['students']->isNotEmpty())
            <div class="card-body py-2 border-bottom d-flex flex-wrap align-items-center gap-2">
                <input type="search" class="form-control form-control-sm" style="max-width:220px" placeholder="Cari mahasiswa…" data-table-search="#tbl-att-matrix" aria-label="Cari mahasiswa">
                @if ($canEdit)
                    <div class="att-mode-bar ms-md-auto" id="att-brush-bar" role="group" aria-label="Mode klik sel">
                        <span class="small text-secondary me-1">Mode klik:</span>
                        <button type="button" class="att-mode-pill active" data-brush="cycle" title="Klik sel untuk berputar: Kosong → H → I → S → A">Siklus (H/I/S/A)</button>
                        <button type="button" class="att-mode-pill" data-brush="hadir">H · Hadir</button>
                        <button type="button" class="att-mode-pill" data-brush="izin">I · Izin</button>
                        <button type="button" class="att-mode-pill" data-brush="sakit">S · Sakit</button>
                        <button type="button" class="att-mode-pill" data-brush="alpa">A · Alpa</button>
                        <button type="button" class="att-mode-pill" data-brush="">Hapus</button>
                    </div>
                @endif
            </div>
        @endif
        <div class="table-responsive">
            <table id="tbl-att-matrix" @if ($canEdit) data-quick-url="{{ route('attendance.quick', $course) }}" @endif class="table table-vcenter table-bordered card-table lms-matrix-table">
                <thead>
                    <tr>
                        <th>Mahasiswa</th>
                        @foreach ($grid['meetings'] as $m)
                            <th class="text-center">
                                @if ($canEdit)
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-sm btn-outline-primary px-2 py-1" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="P{{ $m->number }}: {{ $m->topic }}">
                                            P{{ $m->number }}
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-end" style="min-width:13.5rem;">
                                            <div class="dropdown-header small text-truncate">P{{ $m->number }} — {{ $m->topic }}</div>
                                            <button type="button" class="dropdown-item js-bulk-att"
                                                    data-url="{{ route('attendance.bulk', $m) }}" data-meeting-id="{{ $m->id }}" data-status="hadir" data-scope="empty">
                                                <i class="ti ti-check me-2 text-green"></i>Kosong → Hadir
                                            </button>
                                            <button type="button" class="dropdown-item js-bulk-att"
                                                    data-url="{{ route('attendance.bulk', $m) }}" data-meeting-id="{{ $m->id }}" data-status="hadir" data-scope="all">
                                                <i class="ti ti-checks me-2 text-green"></i>Semua → Hadir
                                            </button>
                                            <button type="button" class="dropdown-item js-bulk-att"
                                                    data-url="{{ route('attendance.bulk', $m) }}" data-meeting-id="{{ $m->id }}" data-status="alpa" data-scope="empty">
                                                <i class="ti ti-circle-x me-2 text-red"></i>Kosong → Alpa
                                            </button>
                                            <div class="dropdown-divider"></div>
                                            <a href="{{ route('attendance.session', $m) }}" class="dropdown-item">
                                                <i class="ti ti-qrcode me-2 text-primary"></i>Buka Sesi QR / Detail
                                            </a>
                                        </div>
                                    </div>
                                @else
                                    <a href="{{ route('attendance.session', $m) }}" class="btn btn-sm btn-outline-primary px-2 py-1" title="Buka sesi absensi: {{ $m->topic }}">P{{ $m->number }}</a>
                                @endif
                            </th>
                        @endforeach
                        <th class="text-center text-nowrap">%</th>
                        <th class="text-center text-nowrap" title="Jumlah absensi terisi (H/I/S/A) dari total pertemuan">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grid['students'] as $s)
                        <tr>
                            <td>{{ $s->name }}<div class="small text-secondary">{{ $s->nim_nip }}</div></td>
                            @foreach ($grid['meetings'] as $m)
                                @php($st = $grid['matrix'][$s->id][$m->id] ?? null)
                                <td class="text-center p-1">
                                    @if ($canEdit)
                                        <button type="button"
                                                class="att-cell-btn"
                                                data-user-id="{{ $s->id }}"
                                                data-meeting-id="{{ $m->id }}"
                                                data-status="{{ $st ?? '' }}"
                                                aria-label="{{ $s->name }} P{{ $m->number }}"
                                                title="{{ $s->name }} · P{{ $m->number }} ({{ $st ? ucfirst($st) : 'Kosong' }})">{{ $st ? $letter[$st][0] : '·' }}</button>
                                    @else
                                        @if ($st)<span class="badge bg-{{ $letter[$st][1] }}-lt">{{ $letter[$st][0] }}</span>@else<span class="text-secondary">·</span>@endif
                                    @endif
                                </td>
                            @endforeach
                            @php($pct = $grid['summary'][$s->id]['percent'])
                            @php($recorded = $grid['summary'][$s->id]['recorded'] ?? 0)
                            @php($totalMeetings = $grid['total_meetings'] ?? $grid['meetings']->count())
                            <td class="text-center fw-bold text-nowrap num {{ ! is_null($pct) && $pct < 75 ? 'text-red' : '' }}" data-pct-user="{{ $s->id }}">{{ is_null($pct) ? '—' : $pct.'%' }}</td>
                            <td class="text-center fw-semibold text-nowrap num {{ $recorded === 0 ? 'text-secondary' : '' }}" data-count-user="{{ $s->id }}">{{ $recorded }}/{{ $totalMeetings }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($canEdit)
        @push('scripts')
        <script>
        (function () {
            var table = document.getElementById('tbl-att-matrix');
            if (!table) return;

            var quickUrl = table.getAttribute('data-quick-url');
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            var stateEl = document.getElementById('att-save-state');
            var sessionsEl = document.getElementById('att-sessions-count');
            var letters = { hadir: 'H', izin: 'I', sakit: 'S', alpa: 'A' };
            var cycleOrder = ['', 'hadir', 'izin', 'sakit', 'alpa'];
            var brush = 'cycle';

            document.querySelectorAll('#att-brush-bar [data-brush]').forEach(function (pill) {
                pill.addEventListener('click', function () {
                    document.querySelectorAll('#att-brush-bar [data-brush]').forEach(function (p) { p.classList.remove('active'); });
                    pill.classList.add('active');
                    brush = pill.getAttribute('data-brush') || '';
                });
            });

            function applyCell(btn, status) {
                var clean = status || '';
                btn.setAttribute('data-status', clean);
                btn.textContent = clean ? (letters[clean] || '·') : '·';
            }

            function syncSummary(data) {
                if (sessionsEl && data.sessions !== undefined) {
                    sessionsEl.textContent = data.sessions;
                }
                if (data.percents) {
                    Object.keys(data.percents).forEach(function (uid) {
                        var cell = document.querySelector('[data-pct-user="' + uid + '"]');
                        if (!cell) return;
                        var p = data.percents[uid];
                        cell.textContent = (p === null || p === undefined) ? '—' : (p + '%');
                        cell.classList.toggle('text-red', p !== null && p !== undefined && p < 75);
                    });
                }
                if (data.recorded && data.total_meetings !== undefined) {
                    Object.keys(data.recorded).forEach(function (uid) {
                        var cell = document.querySelector('[data-count-user="' + uid + '"]');
                        if (!cell) return;
                        var count = data.recorded[uid];
                        cell.textContent = count + '/' + data.total_meetings;
                        cell.classList.toggle('text-secondary', Number(count) === 0);
                    });
                }
            }

            function setStatusMessage(msg, isErr) {
                if (!stateEl) return;
                stateEl.textContent = msg;
                var ok = !isErr && msg.toLowerCase().indexOf('tersimpan') !== -1;
                stateEl.classList.toggle('text-red', !!isErr);
                stateEl.classList.toggle('text-green', ok);
                stateEl.classList.toggle('text-secondary', !isErr && !ok);
            }

            function parseJsonSafe(r, fallbackErr) {
                return r.text().then(function (raw) {
                    var d = null;
                    try { d = raw ? JSON.parse(raw) : null; } catch (e) {}
                    if (!r.ok || !d || !d.ok) {
                        throw new Error((d && d.message) ? d.message : (fallbackErr + ' (HTTP ' + r.status + ')'));
                    }
                    return d;
                });
            }

            table.addEventListener('click', function (e) {
                var btn = e.target.closest('.att-cell-btn');
                if (!btn) return;

                var prev = btn.getAttribute('data-status') || '';
                var next;
                if (brush === 'cycle') {
                    var idx = cycleOrder.indexOf(prev);
                    next = cycleOrder[(idx + 1) % cycleOrder.length];
                } else if (brush === '') {
                    next = '';
                } else {
                    next = (prev === brush) ? '' : brush;
                }

                applyCell(btn, next);
                btn.classList.add('is-saving');
                setStatusMessage('Menyimpan…', false);

                fetch(quickUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({
                        meeting_id: parseInt(btn.getAttribute('data-meeting-id'), 10),
                        user_id: parseInt(btn.getAttribute('data-user-id'), 10),
                        status: next || null
                    })
                })
                .then(function (r) { return parseJsonSafe(r, 'Gagal menyimpan'); })
                .then(function (d) {
                    applyCell(btn, d.status || '');
                    syncSummary(d);
                    setStatusMessage('Tersimpan otomatis', false);
                })
                .catch(function (err) {
                    applyCell(btn, prev);
                    setStatusMessage(err.message || 'Gagal menyimpan perubahan', true);
                })
                .finally(function () {
                    btn.classList.remove('is-saving');
                });
            });

            document.querySelectorAll('.js-bulk-att').forEach(function (item) {
                item.addEventListener('click', function () {
                    var url = item.getAttribute('data-url');
                    var meetingId = item.getAttribute('data-meeting-id');
                    var status = item.getAttribute('data-status');
                    var scope = item.getAttribute('data-scope');
                    setStatusMessage('Menyimpan perubahan kolom…', false);

                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify({ status: status, scope: scope })
                    })
                    .then(function (r) { return parseJsonSafe(r, 'Gagal memperbarui kolom'); })
                    .then(function (d) {
                        var map = d.statuses || {};
                        table.querySelectorAll('.att-cell-btn[data-meeting-id="' + meetingId + '"]').forEach(function (cell) {
                            var uid = cell.getAttribute('data-user-id');
                            applyCell(cell, map[uid] || '');
                        });
                        syncSummary(d);
                        setStatusMessage('Kolom diperbarui & tersimpan', false);
                    })
                    .catch(function (err) {
                        setStatusMessage(err.message || 'Gagal memperbarui kolom', true);
                    });
                });
            });
        })();
        </script>
        @endpush
    @endif
@else
    {{-- Mahasiswa: kehadiran pribadi --}}
    @php($pct = $grid['summary'][$me->id]['percent'] ?? null)
    @php($focusStatus = $focusMeeting ? ($grid['matrix'][$me->id][$focusMeeting->id] ?? null) : null)

    {{-- Prioritas utama: status dan aksi absensi yang relevan sekarang --}}
    <div class="card mb-3 border-primary">
        <div class="card-body">
            <div class="d-flex align-items-start gap-3">
                <span class="avatar bg-primary-lt text-primary"><i class="ti ti-calendar-check fs-2"></i></span>
                <div class="flex-fill min-w-0">
                    <div class="text-secondary small fw-semibold text-uppercase">{{ $focusMeeting?->attendanceOpen() ? 'Absensi aktif' : 'Absensi hari ini' }}</div>
                    @if ($focusMeeting)
                        <h2 class="h3 mt-1 mb-1">Pertemuan {{ $focusMeeting->number }} · {{ $focusMeeting->topic }}</h2>
                        <div class="text-secondary mb-3">
                            {{ $focusMeeting->typeLabel() }}
                            @if ($focusMeeting->attendanceOpen() && $focusMeeting->attendClosesAt())
                                · Dibuka sampai {{ $focusMeeting->attendClosesAt()->translatedFormat('d M, H.i') }}
                            @elseif (! $focusMeeting->attendanceOpen())
                                · Sesi absensi belum dibuka
                            @endif
                        </div>

                        @if ($focusStatus)
                            <span class="badge bg-{{ $letter[$focusStatus][1] }}-lt px-3 py-2"><i class="ti ti-circle-check me-1"></i>{{ ucfirst($focusStatus) }}</span>
                        @elseif ($focusMeeting->attendanceOpen() && $focusMeeting->isMandiri())
                            <form method="POST" action="{{ route('attendance.selfAttend', $focusMeeting) }}">
                                @csrf
                                <button class="btn btn-primary w-100 w-sm-auto" type="submit"><i class="ti ti-hand-click me-1"></i>Tandai Saya Hadir</button>
                            </form>
                        @elseif ($focusMeeting->attendanceOpen())
                            <div class="text-secondary small mb-2"><i class="ti ti-qrcode me-1"></i>Scan QR dari dosen, atau masukkan kodenya di sini:</div>
                            <form class="row g-2 align-items-center" onsubmit="if(this.code.value.trim()){location.href='{{ url('/attend') }}/'+encodeURIComponent(this.code.value.trim());}return false;">
                                <div class="col-7 col-sm-auto">
                                    <input type="text" name="code" class="form-control text-uppercase font-monospace" maxlength="6" autocomplete="off"
                                           aria-label="Kode absensi" placeholder="K7P2QX" style="letter-spacing:.15em" oninput="this.value=this.value.toUpperCase()">
                                </div>
                                <div class="col-5 col-sm-auto">
                                    <button class="btn btn-primary w-100" type="submit"><i class="ti ti-check me-1"></i>Absen</button>
                                </div>
                            </form>
                        @endif
                    @else
                        <h2 class="h3 mt-1 mb-1">Tidak ada absensi aktif</h2>
                        <div class="text-secondary">Absensi akan muncul di sini saat dosen membuka sesi.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cards">
        <div class="col-md-4">
            <div class="card h-100"><div class="card-body">
                <div class="text-secondary">Kehadiran keseluruhan</div>
                <div class="d-flex align-items-end gap-2 mt-1">
                    <div class="h1 display-6 mb-0 {{ ! is_null($pct) && $pct < 75 ? 'text-red' : 'text-green' }}">{{ is_null($pct) ? '—' : $pct.'%' }}</div>
                    <div class="text-secondary mb-2">{{ $grid['summary'][$me->id]['hadir'] ?? 0 }} dari {{ $grid['sessions'] }} sesi</div>
                </div>
                @if (! is_null($pct) && $pct < 75)<span class="badge bg-red-lt mt-2">Di bawah batas 75%</span>@endif
            </div></div>
        </div>
        <div class="col-md-8">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Riwayat per Pertemuan</h3></div>
                <div class="list-group list-group-flush d-md-none">
                    @foreach ($grid['meetings']->sortByDesc('number') as $m)
                        @php($st = $grid['matrix'][$me->id][$m->id] ?? null)
                        <div class="list-group-item py-3">
                            <div class="d-flex align-items-center gap-3">
                                <span class="avatar avatar-sm bg-{{ $st ? $letter[$st][1] : 'secondary' }}-lt">P{{ $m->number }}</span>
                                <div class="flex-fill min-w-0">
                                    <div class="fw-semibold line-clamp-2">{{ $m->topic }}</div>
                                    <div class="small text-secondary">{{ $m->date?->translatedFormat('d M Y') ?? 'Tanggal belum ditentukan' }}</div>
                                </div>
                                @if ($st)<span class="badge bg-{{ $letter[$st][1] }}-lt">{{ ucfirst($st) }}</span>@else<span class="small text-secondary">Belum ada sesi</span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>Pertemuan</th><th>Tanggal</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($grid['meetings'] as $m)
                                @php($st = $grid['matrix'][$me->id][$m->id] ?? null)
                                <tr>
                                    <td>P{{ $m->number }} — {{ $m->topic }}</td>
                                    <td class="text-secondary">{{ $m->date?->translatedFormat('d M Y') ?? '—' }}</td>
                                    <td>@if ($st)<span class="badge bg-{{ $letter[$st][1] }}-lt">{{ ucfirst($st) }}</span>@else<span class="text-secondary">Belum ada sesi</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <details class="card mt-3">
        <summary class="card-body d-flex align-items-center gap-2 fw-semibold" style="cursor:pointer">
            <i class="ti ti-keyboard"></i>Masukkan kode absensi
        </summary>
        <div class="card-body border-top pt-3">
            <form onsubmit="if(this.code.value.trim()){location.href='{{ url('/attend') }}/'+encodeURIComponent(this.code.value.trim());}return false;">
                <div class="input-group">
                    <input type="text" name="code" class="form-control text-uppercase font-monospace" maxlength="6"
                           aria-label="Kode absensi" placeholder="Contoh: K7P2QX" style="letter-spacing:.15em"
                           oninput="this.value=this.value.toUpperCase()">
                    <button class="btn btn-primary" type="submit">Absen</button>
                </div>
                <small class="form-hint">Gunakan kode 6 karakter yang ditampilkan dosen.</small>
            </form>
        </div>
    </details>
@endif
@endsection
