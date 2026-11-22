@extends('layouts.app')

@section('title', 'Edit Kelas')
@section('page-pretitle', $course->name)
@section('page-title', 'Edit Kelas')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas Saya</a></li>
    <li class="breadcrumb-item"><a href="{{ route('courses.show', $course) }}">{{ $course->name }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">Edit</li>
@endsection

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <form class="card" method="POST" data-warn-unsaved action="{{ route('courses.update', $course) }}">
            @csrf
            @method('PUT')
            <div class="card-body">
                @include('courses._form-fields')
            </div>
            <div class="card-footer d-flex flex-wrap gap-2 justify-content-between mobile-action-stack">
                <a href="{{ route('courses.show', $course) }}" class="btn btn-link">Batal</a>
                <button type="submit" class="btn btn-primary" data-loading="Menyimpan…"><i class="ti ti-check me-1"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endsection
