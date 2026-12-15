@extends('layouts.app')

@section('title', 'Analitik')

@section('content')
@include('courses._hero')

{{-- Stat summary --}}
<div class="row row-cards mb-3">
    @foreach ([
        ['Rata-rata', $summary['avg'], $summary['count'] > 0 ? \App\Support\Grades::scoreColor($summary['avg']) : 'secondary'],
        ['Median', $summary['median'], $summary['count'] > 0 ? \App\Support\Grades::scoreColor($summary['median']) : 'secondary'],
        ['Tertinggi', $summary['max'], $summary['count'] > 0 ? \App\Support\Grades::scoreColor($summary['max']) : 'secondary'],
        ['Terendah', $summary['min'], $summary['count'] > 0 ? \App\Support\Grades::scoreColor($summary['min']) : 'secondary'],
        ['Lulus (≥60)', $summary['pass'].' / '.$summary['count'], 'blue'],
    ] as [$label, $value, $color])
        <div class="col-6 col-md">
            <div class="card card-sm"><div class="card-body text-center">
                <div class="h2 mb-0 num {{ $color === 'blue' || $color === 'secondary' ? 'text-'.$color : 'score-text-'.$color }}">{{ $value }}</div>
                <div class="text-secondary small">{{ $label }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="row row-cards">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Distribusi Nilai Akhir</h3></div>
            <div class="card-body">
                <div style="position:relative;height:220px">
                    <div class="skeleton" data-skeleton-for="chartDistribution" style="position:absolute;inset:0"></div>
                    <canvas id="chartDistribution" height="220"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Tren Kehadiran per Pertemuan</h3></div>
            <div class="card-body">
                <div style="position:relative;height:220px">
                    <div class="skeleton" data-skeleton-for="chartAttendance" style="position:absolute;inset:0"></div>
                    <canvas id="chartAttendance" height="220"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Mahasiswa Berisiko</h3>
                <span class="ms-auto badge bg-red-lt">{{ $risk->count() }} mahasiswa</span>
            </div>
            @if ($risk->isEmpty())
                <div class="card-body"><x-empty-state icon="ti-mood-happy" title="Tidak ada mahasiswa berisiko" description="Semua mahasiswa di atas ambang nilai & kehadiran." /></div>
            @else
                <div class="list-group list-group-flush d-md-none">
                    @foreach ($risk as $r)
                        <div class="list-group-item py-3">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="min-w-0">
                                    <div class="fw-bold">{{ $r['student']->name }}</div>
                                    <div class="small text-secondary">{{ $r['student']->nim_nip }}</div>
                                </div>
                                <span class="badge bg-red-lt rounded-pill">{{ $r['letter'] }}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-2 small">
                                <span class="score-text-{{ \App\Support\Grades::scoreColor($r['final']) }} fw-bold">Nilai: {{ $r['final'] }}</span>
                                <span class="text-secondary">·</span>
                                <span class="{{ ! is_null($r['attendance']) && $r['attendance'] < 75 ? 'text-red fw-bold' : 'text-secondary' }}">Hadir: {{ is_null($r['attendance']) ? '—' : $r['attendance'].'%' }}</span>
                            </div>
                            <div class="mt-2">@foreach ($r['reasons'] as $reason)<span class="badge bg-red-lt rounded-pill me-1">{{ $reason }}</span>@endforeach</div>
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>Mahasiswa</th><th class="text-center">Nilai Akhir</th><th class="text-center">Huruf</th><th class="text-center">Kehadiran</th><th>Alasan</th></tr></thead>
                        <tbody>
                            @foreach ($risk as $r)
                                <tr>
                                    <td>{{ $r['student']->name }}<div class="small text-secondary">{{ $r['student']->nim_nip }}</div></td>
                                    <td class="text-center score-text-{{ \App\Support\Grades::scoreColor($r['final']) }} fw-bold">{{ $r['final'] }}</td>
                                    <td class="text-center">{{ $r['letter'] }}</td>
                                    <td class="text-center {{ ! is_null($r['attendance']) && $r['attendance'] < 75 ? 'text-red fw-bold' : '' }}">{{ is_null($r['attendance']) ? '—' : $r['attendance'].'%' }}</td>
                                    <td>@foreach ($r['reasons'] as $reason)<span class="badge bg-red-lt rounded-pill me-1">{{ $reason }}</span>@endforeach</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/chart.umd.min.js') }}"></script>
<script>
    const dist = @json($distribution);
    const att = @json($attendanceTrend);

    function chartTokens() {
        var cs = getComputedStyle(document.documentElement);
        return {
            blue: cs.getPropertyValue('--v3-blue').trim() || '#305DDE',
            green: cs.getPropertyValue('--v3-green').trim() || '#1BAF7A',
            greenSoft: cs.getPropertyValue('--v3-green-soft').trim() || 'rgba(27,175,122,.12)',
            ink: cs.getPropertyValue('--lms-ink-2').trim() || '#666666',
            grid: cs.getPropertyValue('--lms-border').trim() || 'rgba(41,41,41,.10)'
        };
    }

    function clearSkeleton(id) {
        var s = document.querySelector('[data-skeleton-for="' + id + '"]');
        if (s) s.remove();
    }

    var tk = chartTokens();
    var distChart = new Chart(document.getElementById('chartDistribution'), {
        type: 'bar',
        data: { labels: dist.labels, datasets: [{ label: 'Jumlah mahasiswa', data: dist.values, backgroundColor: tk.blue, borderRadius: 6 }] },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { ticks: { color: tk.ink }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0, color: tk.ink }, grid: { color: tk.grid } }
            }
        }
    });
    clearSkeleton('chartDistribution');

    var attChart = new Chart(document.getElementById('chartAttendance'), {
        type: 'line',
        data: { labels: att.labels, datasets: [{ label: '% Hadir', data: att.values, borderColor: tk.green, backgroundColor: tk.greenSoft, fill: true, tension: .3 }] },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { ticks: { color: tk.ink }, grid: { display: false } },
                y: { beginAtZero: true, max: 100, ticks: { color: tk.ink }, grid: { color: tk.grid } }
            }
        }
    });
    clearSkeleton('chartAttendance');

    new MutationObserver(function () {
        var next = chartTokens();
        distChart.data.datasets[0].backgroundColor = next.blue;
        distChart.options.scales.x.ticks.color = next.ink;
        distChart.options.scales.y.ticks.color = next.ink;
        distChart.options.scales.y.grid.color = next.grid;
        distChart.update();

        attChart.data.datasets[0].borderColor = next.green;
        attChart.data.datasets[0].backgroundColor = next.greenSoft;
        attChart.options.scales.x.ticks.color = next.ink;
        attChart.options.scales.y.ticks.color = next.ink;
        attChart.options.scales.y.grid.color = next.grid;
        attChart.update();
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
</script>
@endpush
