@extends('layouts.app')

@section('title', $course->name)

@section('hero-actions')
    @if ($isDosen && ! \App\Support\Monitoring::active())
        @if ($course->isCompleted())
            <form method="POST" action="{{ route('courses.complete', $course) }}">
                @csrf @method('PATCH')
                <button class="btn btn-sm btn-success"><i class="ti ti-lock-open me-1"></i>Buka Kembali</button>
            </form>
        @else
            <a href="{{ route('courses.edit', $course) }}" class="btn btn-sm"><i class="ti ti-edit me-1"></i>Edit</a>
            <div class="dropdown">
                <button class="btn btn-sm btn-icon" type="button" data-bs-toggle="dropdown" aria-label="Opsi kelas lainnya">
                    <i class="ti ti-dots"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    @if ($readiness['can_complete'])
                        <form method="POST" action="{{ route('courses.complete', $course) }}"
                              data-confirm="Tandai kelas ini SELESAI? Setelah selesai, kelas hanya bisa dilihat (read-only). Bisa dibuka kembali bila perlu.">
                            @csrf @method('PATCH')
                            <button class="dropdown-item text-success"><i class="ti ti-circle-check me-2"></i>Tandai Selesai</button>
                        </form>
                    @else
                        <?php
                            $reqText = 'Syarat selesai: '.$readiness['meetings'].'/'.$readiness['max_meetings'].' pertemuan'
                                .(! $readiness['all_graded'] ? ', '.(! $readiness['weight_ok'] ? 'bobot komponen harus 100%' : $readiness['ungraded'].' mhs belum lengkap nilainya') : '');
                        ?>
                        <span class="dropdown-item text-secondary disabled" title="{{ $reqText }}">
                            <i class="ti ti-lock me-2"></i>Tandai Selesai ({{ $readiness['meetings'] }}/{{ $readiness['max_meetings'] }})
                        </span>
                    @endif
                    <div class="dropdown-divider"></div>
                    <form method="POST" action="{{ route('courses.destroy', $course) }}"
                          data-confirm="Hapus kelas ini? Kelas dipindahkan ke tong sampah dan bisa dipulihkan nanti.">
                        @csrf @method('DELETE')
                        <button class="dropdown-item text-danger"><i class="ti ti-trash me-2"></i>Hapus Kelas</button>
                    </form>
                </div>
            </div>
        @endif
    @endif
@endsection

@section('content')
@include('courses._hero')

@unless ($isDosen)
<div class="course-student-home">
    @if ($activeAttendanceMeeting)
        <div class="card border-primary mb-3">
            <div class="card-body">
                <div class="d-flex align-items-start gap-3">
                    <span class="v3-ico-sq v3-ico-tone-blue flex-shrink-0" style="width:2.5rem;height:2.5rem;"><i class="ti ti-qrcode"></i></span>
                    <div class="min-w-0 flex-fill">
                        <div class="text-uppercase text-primary fw-bold" style="font-size:.68rem;letter-spacing:.05em">Absensi sedang dibuka</div>
                        <div class="fw-bold line-clamp-2">Pertemuan {{ $activeAttendanceMeeting->number }} · {{ $activeAttendanceMeeting->topic }}</div>
                        <div class="small text-secondary mt-1">
                            {{ $activeAttendanceMeeting->typeLabel() }}
                            @if ($activeAttendanceMeeting->attendClosesAt())
                                · Sampai {{ $activeAttendanceMeeting->attendClosesAt()->translatedFormat('d M, H.i') }}
                            @endif
                        </div>
                        @if ($activeAttendanceMeeting->isMandiri())
                            <form method="POST" action="{{ route('attendance.selfAttend', $activeAttendanceMeeting) }}" class="mt-3">
                                @csrf
                                <button type="submit" class="btn btn-primary w-100"><i class="ti ti-user-check me-1"></i>Tandai Saya Hadir</button>
                            </form>
                        @else
                            <form class="row g-2 align-items-center mt-2" onsubmit="if(this.code.value.trim()){location.href='{{ url('/attend') }}/'+encodeURIComponent(this.code.value.trim());}return false;">
                                <div class="col-7">
                                    <input type="text" name="code" class="form-control text-uppercase font-monospace" maxlength="6" autocomplete="off"
                                           aria-label="Kode absensi" placeholder="Kode 6 digit" style="letter-spacing:.14em" oninput="this.value=this.value.toUpperCase()">
                                </div>
                                <div class="col-5">
                                    <button class="btn btn-primary w-100" type="submit"><i class="ti ti-check me-1"></i>Absen</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($nextAssignment)
        <div class="card border-primary mb-3">
            <div class="card-body">
                <div class="d-flex align-items-start gap-3">
                    <span class="avatar bg-orange-lt"><i class="ti ti-checklist fs-2"></i></span>
                    <div class="min-w-0 flex-fill">
                        <div class="text-uppercase text-primary fw-bold" style="font-size:.68rem;letter-spacing:.05em">Tugas berikutnya</div>
                        <div class="fw-bold line-clamp-2">{{ $nextAssignment->title }}</div>
                        <div class="d-flex align-items-center gap-2 mt-1"><x-due :date="$nextAssignment->deadline" />@if($nextAssignment->deadline)<span class="text-secondary small">{{ $nextAssignment->deadline->format('H:i') }}</span>@endif</div>
                    </div>
                </div>
                <a href="{{ route('assignments.show', $nextAssignment) }}" class="btn btn-primary w-100 mt-3">Buka Tugas</a>
            </div>
        </div>
    @endif

    @if ($nextMeeting)
        <div class="mb-4">
            <h2 class="h3 mb-2">Pertemuan Berikutnya</h2>
            <a href="{{ route('courses.materials', $course) }}#meeting-materials-{{ $nextMeeting->id }}" class="card card-lift text-reset text-decoration-none">
                <div class="card-body d-flex align-items-center gap-3 py-2 px-3">
                    <time datetime="{{ $nextMeeting->date->format('Y-m-d') }}" class="text-center flex-shrink-0" style="width:2.5rem">
                        <span class="d-block fw-bold fs-3 lh-1">{{ $nextMeeting->date->format('d') }}</span>
                        <span class="d-block text-secondary text-uppercase" style="font-size:.68rem">{{ $nextMeeting->date->translatedFormat('M') }}</span>
                    </time>
                    <div class="min-w-0 flex-fill">
                        <div class="fw-semibold line-clamp-2">{{ $nextMeeting->topic }}</div>
                        <div class="text-secondary small line-clamp-1">Pertemuan {{ $nextMeeting->number }}@if($nextMeeting->location) · {{ $nextMeeting->location }}@endif</div>
                    </div>
                    <i class="ti ti-chevron-right text-secondary flex-shrink-0"></i>
                </div>
            </a>
        </div>
    @endif

    @if ($course->meetings->isNotEmpty())
        <div x-data="{ onlyPending: false }">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <h2 class="h3 mb-0 me-auto">Alur Pembelajaran</h2>
                <ul class="nav nav-pills gap-1 mobile-segmented">
                    <li class="nav-item">
                        <button type="button" class="nav-link" :class="{ 'active': !onlyPending }" @click="onlyPending = false">Semua Pertemuan</button>
                    </li>
                    <li class="nav-item">
                        <button type="button" class="nav-link" :class="{ 'active': onlyPending }" @click="onlyPending = true">Ada Tugas Pending</button>
                    </li>
                </ul>
            </div>

            @foreach ($course->meetings as $meeting)
                @php($hasPendingWork = $meeting->assignments->contains(fn ($a) => ! $studentSubmissions->has($a->id)))
                @php($myAtt = $myAttendance[$meeting->id] ?? null)
                <div class="card mb-3 overflow-hidden" x-show="!onlyPending || {{ $hasPendingWork ? 'true' : 'false' }}">
                    <div class="card-header py-3 d-flex flex-wrap align-items-center gap-3">
                        <span class="v3-meet-num">P{{ $meeting->number }}</span>
                        <div class="min-w-0 flex-fill">
                            <div class="fw-bold responsive-item-title">{{ $meeting->topic }}</div>
                            <div class="d-flex flex-wrap text-secondary small mt-1" style="gap:.15rem .6rem">
                                <span>{{ $meeting->typeLabel() }}</span>
                                @if ($meeting->date)<span>· {{ $meeting->date->translatedFormat('d M Y') }}</span>@endif
                                @if ($meeting->isTatapMuka() && $meeting->location)<span>· {{ $meeting->location }}</span>@endif
                            </div>
                        </div>
                        @if ($myAtt)
                            <span class="badge bg-{{ $myAtt->status === 'hadir' ? 'green' : 'secondary' }}-lt rounded-pill">{{ ucfirst($myAtt->status) }}</span>
                        @elseif ($meeting->isMandiri() && $meeting->attendanceOpen())
                            <form method="POST" action="{{ route('attendance.selfAttend', $meeting) }}">
                                @csrf
                                <button class="btn btn-sm btn-primary"><i class="ti ti-user-check me-1"></i>Tandai Hadir</button>
                            </form>
                        @endif
                    </div>

                    @if (! $meeting->materialsOpen())
                        <div class="card-body py-2 small text-secondary">
                            <i class="ti ti-lock me-1"></i>Materi pertemuan ini dibuka pada {{ $meeting->date?->translatedFormat('l, d M Y') }}.
                        </div>
                    @endif

                    @if (($meeting->materialsOpen() && $meeting->materials->isNotEmpty()) || $meeting->assignments->isNotEmpty())
                        <div class="list-group list-group-flush">
                            @if ($meeting->materialsOpen())
                                @foreach ($meeting->materials as $material)
                                    @if ($material->isText())
                                        <a href="{{ route('courses.materials', $course) }}#meeting-materials-{{ $meeting->id }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-2">
                                            <span class="avatar avatar-sm bg-purple-lt"><i class="ti ti-notes"></i></span>
                                            <span class="min-w-0 flex-fill">
                                                <span class="d-block fw-semibold text-truncate">{{ $material->title }}</span>
                                                <span class="d-block small text-secondary">Materi teks</span>
                                            </span>
                                            <i class="ti ti-chevron-right text-secondary"></i>
                                        </a>
                                    @elseif ($material->isFile())
                                        @php($ext = strtolower(pathinfo($material->path ?? '', PATHINFO_EXTENSION)))
                                        @php($isPdf = $ext === 'pdf')
                                        @php($previewUrl = $isPdf
                                            ? route('materials.preview', $material)
                                            : (in_array($ext, ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'])
                                                ? 'https://view.officeapps.live.com/op/embed.aspx?src='.urlencode(\Illuminate\Support\Facades\Storage::disk('local')->temporaryUrl($material->path, now()->addMinutes(30)))
                                                : null))
                                        <div class="list-group-item d-flex align-items-center gap-3 py-2">
                                            <span class="avatar avatar-sm bg-blue-lt"><x-icon :name="$isPdf ? 'ti-file-type-pdf' : 'scroll-text'" /></span>
                                            <div class="min-w-0 flex-fill">
                                                <div class="fw-semibold text-truncate">{{ $material->title }}</div>
                                                <div class="small text-secondary">{{ strtoupper($ext ?: 'Berkas') }}@if ($material->size_for_humans) · {{ $material->size_for_humans }}@endif</div>
                                            </div>
                                            <div class="btn-list flex-shrink-0">
                                                @if ($previewUrl)
                                                    <button type="button" class="btn btn-sm"
                                                            data-bs-toggle="modal" data-bs-target="#modal-preview"
                                                            data-preview-url="{{ $previewUrl }}"
                                                            data-download-url="{{ route('materials.download', $material) }}"
                                                            data-preview-title="{{ $material->title }}">
                                                        <i class="ti ti-eye me-1"></i>Preview
                                                    </button>
                                                @else
                                                    <a href="{{ route('materials.preview', $material) }}" class="btn btn-sm">Baca</a>
                                                @endif
                                                <a href="{{ route('materials.download', $material) }}" class="btn btn-sm btn-icon" title="Unduh" aria-label="Unduh {{ $material->title }}"><i class="ti ti-download"></i></a>
                                            </div>
                                        </div>
                                    @else
                                        <a href="{{ route('materials.preview', $material) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-2">
                                            <span class="avatar avatar-sm bg-{{ $material->type === 'video' ? 'red' : 'azure' }}-lt"><x-icon :name="$material->type === 'video' ? 'play' : 'link'" /></span>
                                            <span class="min-w-0 flex-fill">
                                                <span class="d-block fw-semibold text-truncate">{{ $material->title }}</span>
                                                <span class="d-block small text-secondary">{{ $material->type === 'video' ? 'Video' : 'Tautan' }}</span>
                                            </span>
                                            <i class="ti ti-external-link text-secondary"></i>
                                        </a>
                                    @endif
                                @endforeach
                            @endif

                            @foreach ($meeting->assignments as $a)
                                @php($sub = $studentSubmissions->get($a->id))
                                @php($st = $sub?->isGraded() ? 'graded' : ($sub?->submitted_at ? ($sub->isLate() ? 'late' : 'submitted') : ($a->isPastDeadline() ? 'overdue' : 'not_started')))
                                <a href="{{ route('assignments.show', $a) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-2">
                                    <span class="avatar avatar-sm bg-{{ $a->isQuiz() ? 'purple' : 'green' }}-lt"><x-icon :name="$a->isQuiz() ? 'ti-help-circle' : 'ti-checklist'" /></span>
                                    <span class="min-w-0 flex-fill">
                                        <span class="d-block fw-bold text-truncate">{{ $a->title }}</span>
                                        <span class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                            <x-learning-status :status="$st" :score="$sub?->score" :max-score="$a->max_score" />
                                            @if ($a->deadline)<span class="small text-secondary"><i class="ti ti-clock me-1"></i>{{ $a->deadline->translatedFormat('d M, H:i') }}</span>@endif
                                        </span>
                                    </span>
                                    <span class="btn btn-sm flex-shrink-0">Buka</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="card"><div class="card-body">
            <x-empty-state icon="ti-calendar-off" title="Belum ada pertemuan" description="Dosen belum menambahkan pertemuan." />
        </div></div>
    @endif

</div>
@else

{{-- ============ DOSEN: MASTER-DETAIL WORKSPACE PERTEMUAN ============ --}}
<div>
                {{-- Checklist onboarding: bantu dosen menyiapkan kelas baru --}}
                @if ($isDosen && ! $course->isCompleted())
                    @php($chkMeetings = $course->meetings->isNotEmpty())
                    @php($chkMaterials = $course->meetings->contains(fn ($m) => $m->materials->isNotEmpty()))
                    @php($chkAssignments = $course->meetings->contains(fn ($m) => $m->assignments->isNotEmpty()))
                    @php($chkGrading = (bool) ($readiness['weight_ok'] ?? false))
                    @php($firstMeetingId = $course->meetings->first()?->id)
                    @php($setupSteps = [
                        [$chkMeetings, 'Tambah pertemuan', 'Buat minimal satu pertemuan untuk mengisi materi & tugas.', 'modal', '#modal-meeting'],
                        [$chkMaterials, 'Unggah materi', 'Tambahkan berkas, tautan, atau video pada pertemuan.', $firstMeetingId ? 'modal' : 'anchor', $firstMeetingId ? '#modal-material-'.$firstMeetingId : '#'],
                        [$chkAssignments, 'Buat tugas atau kuis', 'Beri tugas/kuis agar mahasiswa mulai belajar.', 'link', route('assignments.create', [$course, 'type' => 'tugas'])],
                        [$chkGrading, 'Atur komponen nilai (total 100%)', 'Tab Penilaian → komponen berbobot agar nilai akhir otomatis.', 'link', route('grades.index', $course)],
                    ])
                    @unless (collect($setupSteps)->every(fn ($s) => $s[0]))
                        <div x-data="{ show: localStorage.getItem('lms_setup_{{ $course->id }}') !== '1' }" x-show="show" x-cloak class="card border-primary mb-3">
                            <div class="card-body">
                                <div class="d-flex align-items-start">
                                    <span class="avatar bg-primary-lt text-primary me-3"><i class="ti ti-rocket fs-2"></i></span>
                                    <div class="flex-fill min-w-0">
                                        <h3 class="card-title mb-1">Lengkapi persiapan kelas</h3>
                                        <p class="text-secondary small mb-3">Beberapa langkah lagi agar kelas siap untuk mahasiswa.</p>
                                        <div class="row g-2">
                                            @foreach ($setupSteps as [$done, $title, $desc, $actionKind, $actionTarget])
                                                <div class="col-md-6">
                                                    <div class="d-flex align-items-start gap-2">
                                                        <x-icon :name="$done ? 'circle-check' : 'circle-dashed'" :solid="$done" :size="19" :class="$done ? 'text-green flex-shrink-0' : 'text-secondary flex-shrink-0'" />
                                                        <div class="min-w-0">
                                                            @if (! $done && $actionKind === 'modal')
                                                                <a href="#" class="fw-semibold text-primary text-decoration-none" data-bs-toggle="modal" data-bs-target="{{ $actionTarget }}">{{ $title }} →</a>
                                                            @elseif (! $done && $actionKind === 'link')
                                                                <a href="{{ $actionTarget }}" class="fw-semibold text-primary text-decoration-none">{{ $title }} →</a>
                                                            @else
                                                                <div class="fw-semibold {{ $done ? 'text-decoration-line-through text-secondary' : '' }}">{{ $title }}</div>
                                                            @endif
                                                            @unless ($done)<div class="text-secondary small">{{ $desc }}</div>@endunless
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <button type="button" class="btn-close" aria-label="Sembunyikan" @click="show = false; localStorage.setItem('lms_setup_{{ $course->id }}','1')"></button>
                                </div>
                            </div>
                        </div>
                    @endunless
                @endif
                @php($maxMeetings = \App\Http\Controllers\MeetingController::MAX_MEETINGS)
                @if (($isDosen && ! $course->isCompleted()) || $course->meetings->isNotEmpty())
                    <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
                        <span class="text-secondary small me-auto num">
                            {{ $course->meetings->count() }} / {{ $maxMeetings }} pertemuan
                        </span>
                        @if ($isDosen && ! $course->isCompleted())
                            @if ($course->meetings->count() >= $maxMeetings)
                                <button class="btn btn-sm" disabled title="Maksimal {{ $maxMeetings }} pertemuan" data-bs-toggle="tooltip"><i class="ti ti-plus me-1"></i>Pertemuan</button>
                            @else
                                <button class="btn btn-sm" data-bs-toggle="modal" data-bs-target="#modal-meeting-generate">
                                    <i class="ti ti-calendar-plus me-1"></i>Jadwal Sekaligus
                                </button>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modal-meeting">
                                    <i class="ti ti-plus me-1"></i>Pertemuan
                                </button>
                            @endif
                        @endif
                    </div>
                @endif

                @if ($course->meetings->isEmpty())
                    <div class="card"><div class="card-body">
                        <x-empty-state icon="ti-calendar-off" title="Belum ada pertemuan"
                            description="Tambahkan pertemuan untuk mulai mengunggah materi dan tugas." />
                    </div></div>
                @else
                    <div x-data="{ activeId: {{ $activeMeetingId ?? $course->meetings->first()->id }}, showAll: false }">
                        <div class="row g-3 align-items-start">
                            {{-- Kolom Kiri: Daftar Bab / Pertemuan --}}
                            <div class="col-12 col-lg-4 col-xl-3" x-show="!showAll">
                                <div class="card lms-chapter-list overflow-hidden">
                                    <div class="card-header py-2 d-flex align-items-center justify-content-between">
                                        <span class="small fw-bold text-secondary text-uppercase">Daftar Pertemuan</span>
                                        <button type="button" class="btn btn-sm btn-link p-0" @click="showAll = true">Tampilkan semua</button>
                                    </div>
                                    <div>
                                        @foreach ($course->meetings as $mItem)
                                            <button type="button" class="lms-chapter-item"
                                                    :class="{ 'active': activeId === {{ $mItem->id }} }"
                                                    @click="activeId = {{ $mItem->id }}; showAll = false">
                                                <span class="v3-meet-num">{{ $mItem->number }}</span>
                                                <span class="min-w-0 flex-fill">
                                                    <span class="d-block fw-semibold small line-clamp-1">{{ $mItem->topic }}</span>
                                                    <span class="d-block text-secondary" style="font-size:.72rem;">
                                                        {{ $mItem->date ? $mItem->date->translatedFormat('d M') : $mItem->typeLabel() }}
                                                        · {{ $mItem->materials->count() }} materi
                                                        @if ($mItem->assignments->count()) · {{ $mItem->assignments->count() }} tugas @endif
                                                    </span>
                                                </span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            {{-- Kolom Kanan: Panel Pertemuan Terpilih (atau Semua saat showAll) --}}
                            <div :class="showAll ? 'col-12' : 'col-12 col-lg-8 col-xl-9'">
                                <div x-show="showAll" x-cloak class="mb-2 d-flex justify-content-end">
                                    <button type="button" class="btn btn-sm" @click="showAll = false">
                                        <i class="ti ti-layout-dashboard me-1"></i>Kembali ke tampilan fokus
                                    </button>
                                </div>
                                @foreach ($course->meetings as $meeting)
                                    <div class="card mb-3" x-show="showAll || activeId === {{ $meeting->id }}">
                                        <div class="card-header py-3 d-flex flex-wrap align-items-center gap-3 border-0">
                                            <div class="me-auto d-flex align-items-center gap-3" style="min-width:0;flex:1 1 14rem;">
                                                <span class="v3-meet-num">P{{ $meeting->number }}</span>
                                                <span class="d-block min-w-0 flex-fill">
                                                    <span class="d-block fw-semibold responsive-item-title">{{ $meeting->topic }}</span>
                                                    <span class="d-flex flex-wrap text-secondary small mt-1" style="gap:.15rem .6rem">
                                                        <span>{{ $meeting->isMandiri() ? 'Mandiri' : 'Tatap Muka' }}</span>
                                                        @if ($meeting->date)<span class="text-nowrap">· {{ $meeting->date->translatedFormat('d M Y') }}</span>@endif
                                                        @if ($meeting->isTatapMuka() && $meeting->location)<span class="text-nowrap">· {{ $meeting->location }}</span>@endif
                                                        @if (! $meeting->materialsOpen())
                                                            <span class="text-nowrap text-orange" title="Mahasiswa baru bisa melihat materi mulai tanggal pertemuan">· <i class="ti ti-lock"></i> Dibuka {{ $meeting->date->translatedFormat('d M') }}</span>
                                                        @endif
                                                        <span class="text-nowrap">· {{ $meeting->materials->count() }} materi</span>
                                                        @if ($meeting->assignments->count())<span class="text-nowrap">· {{ $meeting->assignments->count() }} tugas/kuis</span>@endif
                                                    </span>
                                                </span>
                                            </div>
                                            @if (! $course->isCompleted())
                                                <div class="d-flex align-items-center gap-1 ms-auto">
                                                    <a href="{{ route('attendance.session', $meeting) }}" class="btn btn-sm btn-icon" title="Sesi Absensi (QR)" aria-label="Sesi Absensi pertemuan {{ $meeting->number }}">
                                                        <i class="ti ti-qrcode"></i>
                                                    </a>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                            <i class="ti ti-plus me-1"></i>Tambah
                                                        </button>
                                                        <div class="dropdown-menu dropdown-menu-end">
                                                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modal-material-{{ $meeting->id }}">
                                                                <i class="ti ti-file-plus me-2"></i>Materi (Berkas / Tautan / Video)
                                                            </button>
                                                            @if ($aiEnabled)
                                                                <form method="POST" action="{{ route('ai.material.generate', $meeting) }}"
                                                                      data-confirm="Buat draf materi dengan AI untuk pertemuan ini? Materi disusun dari RPS (CPL/CPMK/Sub-CPMK), topik, dan PDF yang sudah ada. Bisa diedit setelahnya.">
                                                                    @csrf
                                                                    <button class="dropdown-item" data-loading="Menyusun materi…"><i class="ti ti-sparkles me-2"></i>Susun Materi AI</button>
                                                                </form>
                                                            @endif
                                                            <div class="dropdown-divider"></div>
                                                            <a href="{{ route('assignments.create', [$course, 'meeting' => $meeting->id, 'type' => 'tugas']) }}" class="dropdown-item">
                                                                <i class="ti ti-checklist me-2"></i>Buat Tugas
                                                            </a>
                                                            <a href="{{ route('assignments.create', [$course, 'meeting' => $meeting->id, 'type' => 'kuis']) }}" class="dropdown-item">
                                                                <i class="ti ti-help-circle me-2"></i>Buat Kuis
                                                            </a>
                                                        </div>
                                                    </div>
                                                    <div class="dropdown">
                                                        <button class="btn btn-sm btn-icon" type="button" data-bs-toggle="dropdown" aria-label="Opsi pertemuan {{ $meeting->number }}">
                                                            <i class="ti ti-dots"></i>
                                                        </button>
                                                        <div class="dropdown-menu dropdown-menu-end">
                                                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#edit-meeting-{{ $meeting->id }}">
                                                                <i class="ti ti-edit me-2"></i>Edit Pertemuan
                                                            </button>
                                                            <a href="{{ route('attendance.session', $meeting) }}" class="dropdown-item">
                                                                <i class="ti ti-qrcode me-2"></i>Sesi Absensi
                                                            </a>
                                                            @if (($duplicateTargetCourses ?? collect())->isNotEmpty())
                                                                <button type="button" class="dropdown-item"
                                                                        data-bs-toggle="modal" data-bs-target="#modal-duplicate-meeting"
                                                                        data-duplicate-url="{{ route('meetings.duplicate', $meeting) }}"
                                                                        data-meeting-label="P{{ $meeting->number }} — {{ $meeting->topic }}">
                                                                    <i class="ti ti-copy me-2"></i>Salin ke kelas lain
                                                                </button>
                                                            @endif
                                                            <div class="dropdown-divider"></div>
                                                            <form method="POST" action="{{ route('meetings.destroy', $meeting) }}"
                                                                  data-confirm="Hapus pertemuan ini beserta materinya?">
                                                                @csrf @method('DELETE')
                                                                <button class="dropdown-item text-danger" aria-label="Hapus pertemuan {{ $meeting->number }}"><i class="ti ti-trash me-2"></i>Hapus Pertemuan</button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="collapse border-top show" id="meeting-{{ $meeting->id }}">
                        <div class="list-group list-group-flush">
                            @forelse ($meeting->materials as $material)
                                @if ($material->isText())
                                    {{-- Materi teks (mis. hasil generate AI) — ditampilkan langsung --}}
                                    <div class="list-group-item">
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="avatar avatar-sm bg-purple-lt me-2"><i class="ti ti-sparkles"></i></span>
                                            <div class="me-auto">
                                                <div class="fw-bold">{{ $material->title }}</div>
                                                <div class="text-secondary small">Materi teks</div>
                                            </div>
                                            @if ($isDosen && ! $course->isCompleted())
                                                <div class="btn-list">
                                                    <button class="btn btn-sm" data-bs-toggle="modal" data-bs-target="#edit-material-{{ $material->id }}"><i class="ti ti-edit me-1"></i>Edit</button>
                                                    <form method="POST" action="{{ route('materials.destroy', $material) }}" data-confirm="Hapus materi ini?">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-ghost-danger" title="Hapus materi" aria-label="Hapus materi {{ $material->title }}"><i class="ti ti-trash"></i></button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="markdown">{!! \Illuminate\Support\Str::markdown($material->content ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                                    </div>
                                    @if ($isDosen)
                                        <div class="modal modal-blur fade" id="edit-material-{{ $material->id }}" tabindex="-1">
                                            <div class="modal-dialog modal-dialog-centered modal-lg">
                                                <form class="modal-content" method="POST" action="{{ route('materials.update', $material) }}">
                                                    @csrf @method('PUT')
                                                    <div class="modal-header"><h5 class="modal-title">Edit Materi Teks</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label class="form-label required">Judul</label>
                                                            <input type="text" name="title" class="form-control" value="{{ $material->title }}" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Isi Materi (Markdown)</label>
                                                            <textarea name="content" class="form-control font-monospace" rows="16">{{ $material->content }}</textarea>
                                                            <small class="form-hint">Mendukung Markdown: <code>## Judul</code>, <code>- poin</code>, <code>**tebal**</code>, dll.</small>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                                                        <button class="btn btn-primary">Simpan</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @endif
                                @else
                                @php($ext = $material->isFile() ? strtolower(pathinfo($material->path ?? '', PATHINFO_EXTENSION)) : '')
                                @php($isPdf = $ext === 'pdf')
                                @php($previewUrl = $isPdf
                                    ? route('materials.preview', $material)
                                    : (in_array($ext, ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'])
                                        ? 'https://view.officeapps.live.com/op/embed.aspx?src='.urlencode(\Illuminate\Support\Facades\Storage::disk('local')->temporaryUrl($material->path, now()->addMinutes(30)))
                                        : null))
                                <div class="list-group-item">
                                    <div class="d-flex align-items-center">
                                        <span class="avatar avatar-sm bg-{{ $material->isFile() ? 'red' : 'azure' }}-lt me-2">
                                            <x-icon :name="$material->isFile() ? 'scroll-text' : ($material->type === 'video' ? 'ti-brand-youtube' : 'link')" />
                                        </span>
                                        <div class="me-auto">
                                            <div class="fw-bold">{{ $material->title }}</div>
                                            <div class="text-secondary small">
                                                {{ ucfirst($material->type) }}@if ($material->size_for_humans) · {{ $material->size_for_humans }}@endif
                                            </div>
                                        </div>
                                        <div class="btn-list">
                                            @if ($isDosen && $isPdf && $aiEnabled)
                                                <form method="POST" action="{{ route('ai.material.summarize', $material) }}">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-purple" title="Ringkasan AI" data-loading="Meringkas…"><i class="ti ti-sparkles me-1"></i>Ringkasan AI</button>
                                                </form>
                                            @endif
                                            @if ($previewUrl)
                                                <button type="button" class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal" data-bs-target="#modal-preview"
                                                        data-preview-url="{{ $previewUrl }}"
                                                        data-download-url="{{ route('materials.download', $material) }}"
                                                        data-preview-title="{{ $material->title }}"
                                                        aria-label="Preview {{ $material->title }}">
                                                    <i class="ti ti-eye me-1"></i>Preview
                                                </button>
                                            @endif
                                            @unless ($material->isFile())
                                                <a href="{{ $material->url }}" target="_blank" rel="noopener" class="btn btn-sm"><i class="ti ti-external-link me-1"></i>Buka</a>
                                            @endunless
                                            @if ($isDosen && ! $course->isCompleted())
                                                <button class="btn btn-sm" data-bs-toggle="modal" data-bs-target="#edit-material-{{ $material->id }}" title="Edit" aria-label="Edit materi {{ $material->title }}"><i class="ti ti-edit"></i></button>
                                                <form method="POST" action="{{ route('materials.destroy', $material) }}"
                                                      data-confirm="Hapus materi ini?">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-ghost-danger" title="Hapus materi" aria-label="Hapus materi {{ $material->title }}"><i class="ti ti-trash"></i></button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                    @if ($material->summary)
                                        <div class="alert alert-purple mt-2 mb-0">
                                            <div class="fw-bold small mb-1"><i class="ti ti-sparkles me-1"></i>Ringkasan AI</div>
                                            <div class="small" style="white-space:pre-line">{{ $material->summary }}</div>
                                        </div>
                                    @endif
                                </div>

                                @if ($isDosen)
                                    <div class="modal modal-blur fade" id="edit-material-{{ $material->id }}" tabindex="-1">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <form class="modal-content" method="POST" action="{{ route('materials.update', $material) }}">
                                                @csrf @method('PUT')
                                                <div class="modal-header"><h5 class="modal-title">Edit Materi</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label required">Judul</label>
                                                        <input type="text" name="title" class="form-control" value="{{ $material->title }}" required>
                                                    </div>
                                                    @unless ($material->isFile())
                                                        <div class="mb-3">
                                                            <label class="form-label required">URL</label>
                                                            <input type="url" name="url" class="form-control" value="{{ $material->url }}" required>
                                                        </div>
                                                    @else
                                                        <div class="text-secondary small">Untuk mengganti berkas, hapus materi ini lalu unggah ulang.</div>
                                                    @endunless
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                                                    <button class="btn btn-primary">Simpan</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                                @endif
                            @empty
                                @if (! $isDosen && ! $meeting->materialsOpen())
                                    <div class="list-group-item text-secondary small"><i class="ti ti-lock me-1"></i>Materi pertemuan ini dibuka pada {{ $meeting->date->translatedFormat('l, d M Y') }}.</div>
                                @else
                                    <div class="list-group-item text-secondary small">Belum ada materi pada pertemuan ini.</div>
                                @endif
                            @endforelse
                        </div>
                        @if ($meeting->assignments->isNotEmpty())
                            <div class="list-group list-group-flush border-top">
                                @foreach ($meeting->assignments as $a)
                                    <div class="list-group-item">
                                        <div class="d-flex align-items-center">
                                            <span class="avatar avatar-sm bg-{{ $a->isQuiz() ? 'purple' : 'green' }}-lt me-2">
                                                <x-icon :name="$a->isQuiz() ? 'ti-help-circle' : 'ti-checklist'" />
                                            </span>
                                            <div class="me-auto">
                                                <a href="{{ route('assignments.show', $a) }}" class="fw-bold text-reset">{{ $a->title }}</a>
                                                <div class="text-secondary small">
                                                    {{ $a->isQuiz() ? 'Kuis' : 'Tugas' }}@if ($a->deadline) · <i class="ti ti-clock"></i> {{ $a->deadline->translatedFormat('d M Y H:i') }}@endif
                                                    @if ($isDosen && ! $a->published) · <span class="badge bg-orange-lt">draf</span>@endif
                                                </div>
                                            </div>
                                            <a href="{{ route('assignments.show', $a) }}" class="btn btn-sm">Buka</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        </div>
                    </div>

                    {{-- Modal tambah materi (per meeting, dosen) --}}
                    @if ($isDosen)
                        <div class="modal modal-blur fade" id="modal-material-{{ $meeting->id }}" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <form class="modal-content" method="POST" action="{{ route('materials.store', $meeting) }}"
                                      enctype="multipart/form-data" x-data="{ type: 'file' }">
                                    @csrf
                                    <div class="modal-header">
                                        <h5 class="modal-title">Tambah Materi — Pertemuan {{ $meeting->number }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label required">Judul</label>
                                            <input type="text" name="title" class="form-control" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label required">Jenis</label>
                                            <select name="type" class="form-select" x-model="type">
                                                <option value="file">Berkas (PDF/PPT/DOC/XLS)</option>
                                                <option value="link">Tautan (Google Drive, dll.)</option>
                                                <option value="video">Video (YouTube)</option>
                                            </select>
                                        </div>
                                        <div class="mb-3" x-show="type === 'file'">
                                            <label class="form-label">Berkas</label>
                                            <input type="file" name="file" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx">
                                            <small class="form-hint">Maks 20 MB. PDF, Word, PowerPoint, atau Excel.</small>
                                        </div>
                                        <div class="mb-3" x-show="type !== 'file'" x-cloak>
                                            <label class="form-label">URL</label>
                                            <input type="url" name="url" class="form-control" placeholder="https://...">
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="btn btn-primary">Tambah</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif

                    {{-- Modal edit pertemuan (dosen) --}}
                    @if ($isDosen && ! $course->isCompleted())
                        <div class="modal modal-blur fade" id="edit-meeting-{{ $meeting->id }}" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <form class="modal-content" method="POST" action="{{ route('meetings.update', $meeting) }}" x-data="{ mtype: '{{ $meeting->type ?? 'tatap_muka' }}' }">
                                    @csrf @method('PUT')
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Pertemuan {{ $meeting->number }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="row">
                                            <div class="col-4 mb-3">
                                                <label class="form-label required">Pertemuan ke-</label>
                                                <input type="number" name="number" class="form-control" min="1" max="{{ \App\Http\Controllers\MeetingController::MAX_MEETINGS }}" value="{{ $meeting->number }}" required>
                                            </div>
                                            <div class="col-8 mb-3">
                                                <label class="form-label">Tanggal</label>
                                                <input type="date" name="date" class="form-control" value="{{ $meeting->date?->format('Y-m-d') }}">
                                            </div>
                                            <div class="col-12 mb-2">
                                                <label class="form-label">Jadwal absensi otomatis <span class="text-secondary">(opsional)</span></label>
                                                <div class="row g-2">
                                                    <div class="col-6"><input type="datetime-local" name="attend_opens_at" class="form-control form-control-sm" value="{{ $meeting->attend_opens_at?->format('Y-m-d\TH:i') }}" aria-label="Absensi buka"></div>
                                                    <div class="col-6"><input type="datetime-local" name="attend_closes_at" class="form-control form-control-sm" value="{{ $meeting->attend_closes_at?->format('Y-m-d\TH:i') }}" aria-label="Absensi tutup"></div>
                                                </div>
                                                <small class="form-hint">Kosongkan = absensi otomatis terbuka sepanjang hari tanggal pertemuan. Isi untuk menentukan jam buka–tutup sendiri.</small>
                                            </div>
                                            <div class="col-12 mb-3">
                                                <label class="form-label required">Jenis Pertemuan</label>
                                                <select name="type" class="form-select" x-model="mtype">
                                                    <option value="tatap_muka">Tatap Muka</option>
                                                    <option value="mandiri">Mandiri (Full LMS)</option>
                                                </select>
                                            </div>
                                            <div class="col-12 mb-3" x-show="mtype === 'tatap_muka'" x-cloak>
                                                <label class="form-label">Lokasi / Ruang</label>
                                                <input type="text" name="location" class="form-control" value="{{ $meeting->location }}" placeholder="Ruang 301 / Gedung A">
                                            </div>
                                            <div class="col-12 mb-3">
                                                <label class="form-label required">Topik</label>
                                                <input type="text" name="topic" class="form-control" value="{{ $meeting->topic }}" required>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label">Deskripsi</label>
                                                <textarea name="description" class="form-control" rows="2">{{ $meeting->description }}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                                        <button class="btn btn-primary">Simpan</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
</div>
@endif

{{-- ============ MODALS (dosen) ============ --}}
@if ($isDosen && ! $course->isCompleted())
    {{-- Tambah pertemuan --}}
    <div class="modal modal-blur fade" id="modal-meeting" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('meetings.store', $course) }}" x-data="{ mtype: '{{ $course->default_meeting_type ?? 'tatap_muka' }}' }">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Pertemuan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-4 mb-3">
                            <label class="form-label required">Pertemuan ke-</label>
                            <input type="number" name="number" class="form-control" min="1" max="{{ \App\Http\Controllers\MeetingController::MAX_MEETINGS }}" value="{{ min($course->meetings->count() + 1, \App\Http\Controllers\MeetingController::MAX_MEETINGS) }}" required>
                        </div>
                        <div class="col-8 mb-3">
                            <label class="form-label">Tanggal</label>
                            <input type="date" name="date" class="form-control">
                        </div>
                        <div class="col-12 mb-2">
                            <label class="form-label">Jadwal absensi otomatis <span class="text-secondary">(opsional)</span></label>
                            <div class="row g-2">
                                <div class="col-6"><input type="datetime-local" name="attend_opens_at" class="form-control form-control-sm" aria-label="Absensi buka"></div>
                                <div class="col-6"><input type="datetime-local" name="attend_closes_at" class="form-control form-control-sm" aria-label="Absensi tutup"></div>
                            </div>
                            <small class="form-hint">Kosongkan = absensi otomatis terbuka sepanjang hari tanggal pertemuan. Isi untuk menentukan jam buka–tutup sendiri.</small>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label required">Jenis Pertemuan</label>
                            <select name="type" class="form-select" x-model="mtype">
                                <option value="tatap_muka">Tatap Muka</option>
                                <option value="mandiri">Mandiri (Full LMS)</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3" x-show="mtype === 'tatap_muka'" x-cloak>
                            <label class="form-label">Lokasi / Ruang</label>
                            <input type="text" name="location" class="form-control" placeholder="Ruang 301 / Gedung A">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label required">Topik</label>
                            <input type="text" name="topic" class="form-control" placeholder="Pengantar..." required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Deskripsi</label>
                            <textarea name="description" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Tambah</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Buat banyak pertemuan sekaligus (mingguan) --}}
    @php($maxMeetings = \App\Http\Controllers\MeetingController::MAX_MEETINGS)
    <div class="modal modal-blur fade" id="modal-meeting-generate" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('meetings.generate', $course) }}" x-data="{ mtype: '{{ $course->default_meeting_type ?? 'tatap_muka' }}' }">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-calendar-plus me-1"></i>Buat Jadwal Pertemuan Sekaligus</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label required" for="gen-count">Jumlah pertemuan</label>
                            <input type="number" name="count" id="gen-count" class="form-control" min="1" max="{{ $maxMeetings }}" value="{{ $maxMeetings }}" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label required" for="gen-interval">Jarak (hari)</label>
                            <input type="number" name="interval_days" id="gen-interval" class="form-control" min="1" max="31" value="7" required>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label required" for="gen-first">Tanggal pertemuan 1</label>
                            <input type="date" name="first_date" id="gen-first" class="form-control" required>
                            <small class="form-hint">Pertemuan berikutnya otomatis dijadwalkan tiap jarak hari di atas (default seminggu sekali).</small>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label required" for="gen-type">Jenis pertemuan</label>
                            <select name="type" id="gen-type" class="form-select" x-model="mtype">
                                <option value="tatap_muka">Tatap Muka</option>
                                <option value="mandiri">Mandiri (Full LMS)</option>
                            </select>
                        </div>
                        <div class="col-12 mb-3" x-show="mtype === 'tatap_muka'" x-cloak>
                            <label class="form-label" for="gen-location">Lokasi / Ruang</label>
                            <input type="text" name="location" id="gen-location" class="form-control" placeholder="Ruang 301 / Gedung A">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label" for="gen-topics">Topik per pertemuan <span class="text-secondary">(opsional, satu baris = satu pertemuan)</span></label>
                            <textarea name="topics" id="gen-topics" class="form-control" rows="6" placeholder="Pengantar Manajemen&#10;Fungsi Perencanaan&#10;…"></textarea>
                            <small class="form-hint">Baris kosong/kurang → topik diisi "Pertemuan N" dan bisa diedit nanti.</small>
                        </div>
                        <div class="col-12">
                            <label class="form-check">
                                <input type="checkbox" name="exams" value="1" class="form-check-input" checked>
                                <span class="form-check-label">Tandai pertemuan 8 sebagai UTS dan 16 sebagai UAS (bila topiknya kosong)</span>
                            </label>
                        </div>
                    </div>
                    <div class="alert alert-info mb-0 mt-3">
                        <i class="ti ti-lock me-1"></i>Materi tiap pertemuan baru terlihat oleh mahasiswa mulai tanggal pertemuannya. Pertemuan yang nomornya sudah ada akan dilewati.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" data-loading="Membuat jadwal…">Buat Jadwal</button>
                </div>
            </form>
        </div>
    </div>

    @if (($duplicateTargetCourses ?? collect())->isNotEmpty())
        <div class="modal modal-blur fade" id="modal-duplicate-meeting" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="" id="duplicate-meeting-form">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Salin Pertemuan ke Kelas Lain</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-secondary small mb-3">Pertemuan: <strong id="duplicate-meeting-label">—</strong></p>
                        <div class="mb-3">
                            <label class="form-label required" for="dup-meet-course">Kelas tujuan</label>
                            <select name="target_course_id" id="dup-meet-course" class="form-select" required>
                                @foreach ($duplicateTargetCourses as $tc)
                                    <option value="{{ $tc->id }}" @selected($tc->id === $course->id)>
                                        {{ $tc->name }}@if ($tc->class_name) ({{ $tc->class_name }})@endif · {{ $tc->code }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="vstack gap-2">
                            <label class="form-check">
                                <input type="checkbox" name="include_materials" value="1" class="form-check-input" checked>
                                <span class="form-check-label">Ikutkan seluruh materi pertemuan</span>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" name="include_assignments" value="1" class="form-check-input" checked>
                                <span class="form-check-label">Ikutkan tugas &amp; kuis pada pertemuan ini</span>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" name="publish_assignments" value="1" class="form-check-input">
                                <span class="form-check-label">Langsung publikasikan tugas/kuis yang disalin</span>
                                <span class="form-hint d-block">Jika tidak dicentang, tugas/kuis tersimpan sebagai Draft.</span>
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-link" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" data-loading="Menyalin…"><i class="ti ti-copy me-1"></i>Salin Pertemuan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

@endif

{{-- Modal preview materi (PDF) — tersedia untuk dosen & mahasiswa --}}
<div class="modal modal-blur fade" id="modal-preview" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-truncate" id="preview-title">Preview Materi</h5>
                <a href="#" id="preview-download" class="btn btn-sm ms-auto"><i class="ti ti-download me-1"></i>Unduh</a>
                <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0" style="height:80vh">
                <iframe id="preview-frame" src="" title="Preview materi" style="width:100%;height:100%;border:0"></iframe>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    [x-cloak]{display:none!important;}
    .meeting-chevron{transition:transform .2s ease;}
    .collapsed .meeting-chevron{transform:rotate(-90deg);}
</style>
@endpush

@push('scripts')
<script>
    // Preview materi: isi iframe modal dari tombol yang diklik.
    (function () {
        var modal = document.getElementById('modal-preview');
        if (!modal) return; // cukup elemen modal-nya; event show.bs.modal dipicu Tabler saat dibuka
        var frame = document.getElementById('preview-frame');
        var titleEl = document.getElementById('preview-title');
        var dl = document.getElementById('preview-download');
        modal.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            frame.src = btn.getAttribute('data-preview-url') || '';
            titleEl.textContent = btn.getAttribute('data-preview-title') || 'Preview Materi';
            if (dl) dl.setAttribute('href', btn.getAttribute('data-download-url') || '#');
        });
        // Hentikan pemuatan saat modal ditutup.
        modal.addEventListener('hidden.bs.modal', function () { frame.src = ''; });
    })();

    // Modal salin pertemuan: isi action form & label pertemuan yang dipilih.
    (function () {
        var modal = document.getElementById('modal-duplicate-meeting');
        if (!modal) return;
        var form = document.getElementById('duplicate-meeting-form');
        var labelEl = document.getElementById('duplicate-meeting-label');
        modal.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            form.setAttribute('action', btn.getAttribute('data-duplicate-url') || '');
            labelEl.textContent = btn.getAttribute('data-meeting-label') || '—';
        });
    })();
</script>
@endpush
