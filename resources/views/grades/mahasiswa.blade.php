@extends('layouts.app')

@section('title', 'Nilai Saya')

@section('content')
@include('courses._hero')

<div class="row justify-content-center">
    <div class="col-lg-8">
        @if ($components->isEmpty())
            <div class="card"><div class="card-body"><x-empty-state icon="ti-clipboard-off" title="Belum ada komponen nilai" description="Dosen belum mengatur komponen penilaian." /></div></div>
        @else
            @php($gradedCount = $components->filter(fn($c) => ! is_null($row['components'][$c->id] ?? null))->count())
            @php($allGraded = $gradedCount === $components->count())
            <div class="card mb-3">
                <div class="card-body">
                    <div class="text-secondary small">{{ $allGraded ? 'Nilai akhir' : 'Progres penilaian' }}</div>
                    @if ($gradedCount === 0)
                        <div class="d-flex align-items-end gap-3 mt-1">
                            <div class="h1 display-6 mb-0 num text-secondary">—</div>
                            <span class="text-secondary mb-2">belum ada komponen dinilai</span>
                        </div>
                    @else
                        @php($finalVal = $row['final'] ?? 0)
                        @php($finalColor = \App\Support\Grades::scoreColor($finalVal))
                        <div class="d-flex align-items-end gap-3 mt-1">
                            <div class="h1 display-6 mb-0 num score-text-{{ $finalColor }}">{{ \App\Support\Grades::num($finalVal) }}</div>
                            @if($allGraded)
                                @php($letter = $row['letter'] ?? '-')
                                <span class="badge bg-{{ $finalColor }}-lt fs-3 mb-2">{{ $letter }}</span>
                            @else
                                <span class="text-secondary mb-2">sementara</span>
                            @endif
                        </div>
                    @endif
                    <div class="progress progress-sm mt-3"><div class="progress-bar" style="width:{{ $components->count() ? ($gradedCount / $components->count() * 100) : 0 }}%"></div></div>
                    <div class="small text-secondary mt-1">{{ $gradedCount }} dari {{ $components->count() }} komponen sudah dinilai</div>
                </div>
            </div>
            <div class="card overflow-hidden">
                <div class="card-header"><h3 class="card-title mb-0">Rincian per Komponen</h3></div>
                <div class="list-group list-group-flush">
                    @foreach ($components as $c)
                        @php($score = $row['components'][$c->id] ?? null)
                        @php($bd = ($breakdown[$c->id] ?? ['kind' => 'manual', 'items' => []]))
                        @php($items = $bd['items'] ?? [])
                        @php($hasDetails = ! empty($items) || $c->isAttendance())
                        <div class="list-group-item" x-data="{ open: false }">
                            <div class="d-flex align-items-center gap-3" @if ($hasDetails) role="button" @click="open = !open" style="cursor:pointer;" @endif>
                                <span class="v3-ico-sq v3-ico-tone-blue"><i class="ti ti-clipboard-check"></i></span>
                                <div class="min-w-0 flex-fill">
                                    <div class="fw-semibold line-clamp-2">{{ $c->name }}</div>
                                    <div class="small text-secondary">
                                        Bobot {{ $c->weight }}%
                                        @if (! empty($items)) · {{ count($items) }} tugas/kuis @elseif ($c->isAttendance()) · otomatis dari absensi @endif
                                    </div>
                                </div>
                                <div class="text-end">
                                    @if (is_null($score))
                                        <div class="fw-bold fs-4">—</div>
                                        <div class="small text-secondary">Belum dinilai</div>
                                    @else
                                        <div><span class="badge bg-{{ \App\Support\Grades::scoreColor($score) }}-lt fs-4 num">{{ \App\Support\Grades::num($score) }}</span></div>
                                        <div class="small text-secondary mt-1">Kontribusi {{ round($score * $c->weight / 100, 2) }}</div>
                                    @endif
                                </div>
                                @if ($hasDetails)
                                    <i class="ti ti-chevron-down text-secondary flex-shrink-0" :style="open ? 'transform:rotate(180deg);transition:transform .15s' : 'transition:transform .15s'"></i>
                                @endif
                            </div>

                            @if ($hasDetails)
                                <div x-show="open" x-cloak class="mt-3 pt-2 border-top">
                                    @if ($c->isAttendance())
                                        <div class="d-flex align-items-center justify-content-between small">
                                            <span class="text-secondary">Persentase kehadiran Anda di kelas ini</span>
                                            <a href="{{ route('attendance.index', $course) }}" class="fw-semibold text-primary text-decoration-none">
                                                {{ is_null($bd['percent'] ?? null) ? 'Belum ada sesi' : $bd['percent'].'%' }} · Lihat absensi →
                                            </a>
                                        </div>
                                    @else
                                        <div class="vstack gap-2">
                                            @foreach ($items as $item)
                                                <a href="{{ $item['url'] }}" class="d-flex align-items-center justify-content-between gap-2 text-reset text-decoration-none p-2 rounded-3 bg-body-tertiary">
                                                    <div class="min-w-0">
                                                        <div class="fw-semibold small text-truncate">{{ $item['title'] }}</div>
                                                        @if ($item['feedback'])
                                                            <div class="text-secondary text-truncate" style="font-size:.74rem;">{{ $item['feedback'] }}</div>
                                                        @endif
                                                    </div>
                                                    @if (is_null($item['score']))
                                                        <span class="badge bg-secondary-lt rounded-pill flex-shrink-0">Belum</span>
                                                    @else
                                                        <span class="badge bg-{{ \App\Support\Grades::scoreColor($item['score'], (float) $item['max_score']) }}-lt rounded-pill flex-shrink-0 num">
                                                            {{ \App\Support\Grades::num($item['score']) }} / {{ $item['max_score'] }}
                                                        </span>
                                                    @endif
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
