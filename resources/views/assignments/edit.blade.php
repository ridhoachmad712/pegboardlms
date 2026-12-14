@extends('layouts.app')

@section('title', 'Edit')
@section('page-pretitle', $course->name)
@section('page-title', 'Edit ' . ($type === 'kuis' ? 'Kuis' : 'Tugas'))

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-11">
        <form method="POST" enctype="multipart/form-data" data-warn-unsaved action="{{ route('assignments.update', $assignment) }}">
            @csrf @method('PUT')
            @include('assignments._form-fields', ['isCreate' => false])
            <div class="card mt-3">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-end gap-2 mobile-action-stack">
                    <a href="{{ route('assignments.show', $assignment) }}" class="btn btn-link me-sm-auto">Batal</a>
                    <button type="submit" class="btn btn-primary" data-loading="Menyimpan…">
                        <i class="ti ti-check me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
