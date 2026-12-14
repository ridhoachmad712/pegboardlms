@extends('layouts.app')
@section('title', 'Ringkasan Admin')
@section('page-pretitle', 'Administrasi')
@section('page-title', 'Ringkasan admin')

@section('content')
<p class="admin-page-description">Kelola akses dosen dan administrasi aplikasi dari satu tempat.</p>
<div class="admin-stats" aria-label="Ringkasan pengguna dan kelas">
    <a href="{{ route('admin.lecturers.index', ['status' => 'pending']) }}" class="admin-stat"><span class="admin-stat-label"><i class="ti ti-hourglass text-orange" aria-hidden="true"></i>Menunggu aktivasi</span><strong>{{ number_format($pendingCount) }}</strong></a>
    <a href="{{ route('admin.lecturers.index', ['status' => 'active']) }}" class="admin-stat"><span class="admin-stat-label"><i class="ti ti-school text-primary" aria-hidden="true"></i>Dosen aktif</span><strong>{{ number_format($activeCount) }}</strong></a>
    <a href="{{ route('admin.students.index') }}" class="admin-stat"><span class="admin-stat-label"><i class="ti ti-users text-primary" aria-hidden="true"></i>Mahasiswa</span><strong>{{ number_format($studentCount) }}</strong></a>
    <a href="{{ route('admin.courses.index', ['status' => \App\Models\Course::STATUS_ACTIVE]) }}" class="admin-stat"><span class="admin-stat-label"><i class="ti ti-books text-primary" aria-hidden="true"></i>Kelas aktif</span><strong>{{ number_format($courseCount) }}</strong></a>
</div>
<div class="row g-3">
    <div class="col-lg-8">
        <section class="card" aria-labelledby="pending-title">
            <div class="card-header"><div><h2 class="card-title" id="pending-title">Perlu ditindaklanjuti</h2><p class="small text-secondary mb-0 mt-1">Pendaftaran terlama ditampilkan lebih dahulu.</p></div><a href="{{ route('admin.lecturers.index') }}" class="btn btn-sm ms-auto">Lihat semua</a></div>
            <div class="list-group list-group-flush">
                @forelse ($pendingLecturers as $lecturer)
                    <div class="list-group-item admin-person-row">
                        <x-avatar :name="$lecturer->name" :url="$lecturer->avatarUrl()" />
                        <a href="{{ route('admin.lecturers.show', $lecturer) }}" class="admin-person-main text-reset text-decoration-none">
                            <strong>{{ $lecturer->name }}</strong>
                            <span class="text-secondary small">{{ $lecturer->institution ?: $lecturer->email }}</span>
                            <span class="small text-secondary">Terdaftar {{ $lecturer->created_at->translatedFormat('d M Y') }}</span>
                        </a>
                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <form method="POST" action="{{ route('admin.lecturers.activate', $lecturer) }}" data-confirm="Aktifkan akun dosen {{ $lecturer->name }}?">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-primary"><i class="ti ti-check me-1"></i>Aktifkan</button>
                            </form>
                            <a href="{{ route('admin.lecturers.show', $lecturer) }}" class="btn btn-sm btn-icon" aria-label="Detail {{ $lecturer->name }}" title="Lihat detail">
                                <i class="ti ti-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="card-body"><x-empty-state icon="ti-circle-check" title="Tidak ada aktivasi tertunda" description="Pendaftaran dosen baru akan muncul di sini." /></div>
                @endforelse
            </div>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="card" aria-labelledby="admin-quick-title"><div class="card-header"><h2 class="card-title" id="admin-quick-title">Akses cepat</h2></div><div class="list-group list-group-flush">
            <a href="{{ route('admin.ai.edit') }}" class="list-group-item list-group-item-action admin-person-row">
                <x-icon name="ti-sparkles" :size="24" class="text-primary" />
                <div class="admin-person-main">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <strong>Integrasi AI</strong>
                        <span class="badge bg-{{ ($aiConfigured ?? false) ? 'green' : 'secondary' }}-lt rounded-pill">
                            {{ ($aiConfigured ?? false) ? 'Aktif · '.($aiProviderLabel ?? 'AI') : 'Belum diatur' }}
                        </span>
                    </div>
                    <span class="small text-secondary">API key, model, dan asisten penilaian</span>
                </div>
                <x-icon name="chevron-right" class="text-secondary" />
            </a>
            @foreach ([['admin.semesters.index', 'ti-calendar-stats', 'Semester', 'Atur periode akademik aktif'], ['admin.settings.edit', 'ti-palette', 'Tampilan aplikasi', 'Identitas, logo, dan warna'], ['admin.backups.index', 'ti-database', 'Backup database', 'Cadangkan dan unduh data']] as [$route, $icon, $label, $description])
                <a href="{{ route($route) }}" class="list-group-item list-group-item-action admin-person-row"><x-icon :name="$icon" :size="24" class="text-primary" /><div class="admin-person-main"><strong>{{ $label }}</strong><span class="small text-secondary">{{ $description }}</span></div><x-icon name="chevron-right" class="text-secondary" /></a>
            @endforeach
        </div></section>
    </div>
</div>
@endsection
