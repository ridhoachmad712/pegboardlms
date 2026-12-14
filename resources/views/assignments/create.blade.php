@extends('layouts.app')

@section('title', 'Buat ' . ($type === 'kuis' ? 'Kuis' : 'Tugas'))
@section('page-pretitle', $course->name)
@section('page-title', 'Buat ' . ($type === 'kuis' ? 'Kuis' : 'Tugas'))

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-11">
        <form method="POST" enctype="multipart/form-data" data-warn-unsaved action="{{ route('assignments.store', $course) }}">
            @csrf
            @include('assignments._form-fields', ['isCreate' => true])
            <div class="card mt-3">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-end gap-2 mobile-action-stack">
                    <a href="{{ route('courses.show', $course) }}" class="btn btn-link me-sm-auto">Batal</a>
                    <button type="submit" name="published" value="0" class="btn">
                        <i class="ti ti-eye-off me-1"></i>Simpan Draft
                    </button>
                    <button type="submit" name="published" value="1" class="btn btn-primary" data-loading="Menyimpan…">
                        <i class="ti ti-check me-1"></i>{{ $type === 'kuis' ? 'Simpan & Lanjut ke Soal' : 'Publikasikan Tugas' }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
