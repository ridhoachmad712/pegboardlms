@extends('layouts.app')

@section('title', 'Buat Kelas')
@section('page-pretitle', 'Perkuliahan')
@section('page-title', 'Buat Kelas Baru')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('courses.index') }}">Kelas Saya</a></li>
    <li class="breadcrumb-item active" aria-current="page">Buat Kelas</li>
@endsection

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <form class="card" method="POST" data-warn-unsaved action="{{ route('courses.store') }}">
            @csrf
            <div class="card-body">
                @include('courses._form-fields')
            </div>
            <div class="card-footer d-flex flex-wrap gap-2 justify-content-end mobile-action-stack">
                <a href="{{ route('courses.index') }}" class="btn btn-link">Batal</a>
                <button type="submit" class="btn btn-primary" data-loading="Menyimpan…"><i class="ti ti-check me-1"></i>Simpan Kelas</button>
            </div>
        </form>
    </div>
</div>
@endsection
