@extends('layouts.app')

@section('title', 'Pengumuman')

@section('hero-actions')
    @if (auth()->user()->isDosen() && ! $course->isCompleted())
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-announce"><i class="ti ti-plus me-1"></i>Buat Pengumuman</button>
    @endif
@endsection

@section('content')
@include('courses._hero')

<div class="row justify-content-center">
    <div class="col-lg-8">
        @forelse ($announcements as $a)
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex align-items-start gap-3">
                        <span class="avatar avatar-sm bg-orange-lt flex-shrink-0"><i class="ti ti-speakerphone"></i></span>
                        <div class="flex-fill min-w-0">
                            <div class="d-flex align-items-start gap-2">
                                <h3 class="card-title mb-0 responsive-item-main responsive-item-title">{{ $a->title }}</h3>
                                @if (auth()->user()->isDosen() && ! $course->isCompleted())
                                    <form method="POST" action="{{ route('announcements.destroy', $a) }}" class="ms-auto" data-confirm="Hapus pengumuman?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-ghost-danger" title="Hapus pengumuman" aria-label="Hapus pengumuman"><i class="ti ti-trash"></i></button>
                                    </form>
                                @endif
                            </div>
                            <div class="text-secondary small mt-1">{{ $a->author->name }}</div>
                            <time class="d-block text-secondary small mb-2" datetime="{{ $a->created_at->toIso8601String() }}">{{ $a->created_at->translatedFormat('d M Y, H:i') }}</time>
                            <div class="announcement-content content-prose" style="white-space:pre-line">{{ $a->content }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="card"><div class="card-body">
                <x-empty-state icon="ti-speakerphone" title="Belum ada pengumuman"
                    :description="auth()->user()->isDosen() ? 'Sampaikan informasi penting ke seluruh mahasiswa kelas.' : 'Dosen belum membuat pengumuman.'">
                    @if (auth()->user()->isDosen() && ! $course->isCompleted())
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-announce"><i class="ti ti-plus me-1"></i>Buat Pengumuman</button>
                    @endif
                </x-empty-state>
            </div></div>
        @endforelse

        @if ($announcements->hasPages())
            <div class="mt-2">{{ $announcements->links() }}</div>
        @endif
    </div>
</div>

@if (auth()->user()->isDosen() && ! $course->isCompleted())
    <div class="modal modal-blur fade" id="modal-announce" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('announcements.store', $course) }}">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Buat Pengumuman</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label required">Judul</label><input type="text" name="title" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label required">Isi</label><textarea name="content" class="form-control" rows="5" required></textarea></div>
                    <div class="text-secondary small"><i class="ti ti-bell me-1"></i>Semua mahasiswa kelas akan menerima notifikasi.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Publikasikan</button></div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        // Buka modal otomatis bila datang dari pintasan "Buat Pengumuman" (?compose=1)
        document.addEventListener('DOMContentLoaded', function () {
            var bs = window.bootstrap || (window.tabler && (window.tabler.bootstrap || window.tabler));
            if (new URLSearchParams(location.search).has('compose') && bs && bs.Modal) {
                var el = document.getElementById('modal-announce');
                if (el) bs.Modal.getOrCreateInstance(el).show();
            }
        });
    </script>
    @endpush
@endif
@endsection
