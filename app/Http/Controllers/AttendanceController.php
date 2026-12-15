<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksCourseAccess;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Meeting;
use App\Services\AttendanceService;
use App\Support\Monitoring;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    use ChecksCourseAccess;

    /** Rekap kehadiran kelas (grid) untuk dosen; daftar pribadi untuk mahasiswa. */
    public function index(Request $request, Course $course, AttendanceService $service): View
    {
        $this->ensureCourseAccess($request, $course);

        $grid = $service->gridForCourse($course);

        $isDosen = $request->user()->isDosen();
        $focusMeeting = null;
        if (! $isDosen) {
            $grid['meetings']->load(['tokens' => fn ($q) => $q->where('expires_at', '>', now())]);
            $focusMeeting = $grid['meetings']->first(fn (Meeting $meeting) => $meeting->attendanceOpen())
                ?? $grid['meetings']->first(fn (Meeting $meeting) => $meeting->date?->isToday());
        }

        return view('attendance.index', [
            'course' => $course,
            'grid' => $grid,
            'isDosen' => $isDosen,
            'me' => $request->user(),
            'focusMeeting' => $focusMeeting,
        ]);
    }

    /** Halaman sesi absensi satu pertemuan (dosen): QR + edit manual. */
    public function session(Request $request, Meeting $meeting): View
    {
        $this->ensureCourseOwner($request, $meeting->course);

        // Selama jendela terjadwal terbuka, pastikan token otomatis tersedia (QR/kode langsung siap).
        // Admin yang memantau atau kelas selesai hanya melihat; jangan membuat token baru.
        $token = (Monitoring::active($request) || $meeting->course->isCompleted())
            ? $meeting->activeToken()
            : $meeting->ensureActiveToken();
        $qr = null;
        if ($token && $meeting->isTatapMuka()) {
            $url = route('attendance.attend', $token->token);
            $qr = $this->qrDataUri($url);
        }

        $students = $meeting->course->students()->get();
        $attendances = $meeting->attendances()->get()->keyBy('user_id');

        return view('attendance.session', compact('meeting', 'token', 'qr', 'students', 'attendances'));
    }

    /** Status kehadiran real-time (untuk polling mode proyektor / live counter dosen). */
    public function liveStatus(Request $request, Meeting $meeting): JsonResponse
    {
        $this->ensureCourseOwner($request, $meeting->course);

        $total = $meeting->course->students()->count();
        $records = $meeting->attendances()->get(['user_id', 'status', 'method']);
        $counts = $records->countBy('status');
        $token = $meeting->activeToken();

        return response()->json([
            'total' => $total,
            'recorded' => $records->count(),
            'hadir' => (int) ($counts['hadir'] ?? 0),
            'izin' => (int) ($counts['izin'] ?? 0),
            'sakit' => (int) ($counts['sakit'] ?? 0),
            'alpa' => (int) ($counts['alpa'] ?? 0),
            'records' => $records->map(fn ($a) => [
                'user_id' => $a->user_id,
                'status' => $a->status,
                'method' => $a->method,
            ])->values(),
            'token' => $token ? [
                'code' => $token->code,
                'expires_in' => max(0, (int) now()->diffInSeconds($token->expires_at, false)),
            ] : null,
        ]);
    }

    /** Mulai sesi absensi. Tatap Muka → QR 15 menit; Mandiri → jendela swa-presensi (hari). */
    public function start(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->ensureCourseOwner($request, $meeting->course);

        if ($meeting->isMandiri()) {
            $days = max(1, min(60, (int) $request->input('days', 7)));
            $meeting->tokens()->create([
                'token' => (string) Str::uuid(),
                'code' => \App\Models\AttendanceToken::generateCode(),
                'expires_at' => now()->addDays($days),
            ]);

            return redirect()->route('attendance.session', $meeting)
                ->with('status', "Presensi mandiri dibuka selama {$days} hari.");
        }

        $meeting->tokens()->create([
            'token' => (string) Str::uuid(),
            'code' => \App\Models\AttendanceToken::generateCode(),
            'expires_at' => now()->addMinutes(15),
        ]);

        return redirect()->route('attendance.session', $meeting)
            ->with('status', 'Sesi absensi dimulai. QR berlaku 15 menit.');
    }

    /** Tutup sesi/jendela presensi (kedaluwarsakan token aktif). */
    public function close(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->ensureCourseOwner($request, $meeting->course);

        // Kedaluwarsakan token manual + tutup jendela terjadwal (bila sedang aktif).
        $meeting->tokens()->where('expires_at', '>', now())->update(['expires_at' => now()]);
        if ($meeting->scheduledOpen()) {
            $meeting->update(['attend_closes_at' => now()]);
        }

        return back()->with('status', 'Presensi ditutup.');
    }

    /** Swa-presensi mahasiswa untuk pertemuan Mandiri (selama jendela terbuka). */
    public function selfAttend(Request $request, Meeting $meeting): RedirectResponse
    {
        $user = $request->user();
        $meeting->loadMissing('course');

        abort_unless($meeting->isMandiri(), 404);
        abort_if($meeting->course->isCompleted(), 403, 'Kelas ini sudah selesai (read-only).');
        abort_unless(
            $user->isMahasiswa() && $meeting->course->students()->whereKey($user->id)->exists(),
            403,
        );

        if (! $meeting->attendanceOpen()) {
            return back()->with('error', 'Presensi pertemuan ini sedang tidak dibuka.');
        }

        $att = Attendance::firstOrNew(['meeting_id' => $meeting->id, 'user_id' => $user->id]);
        if ($att->exists && $att->status === 'hadir') {
            return back()->with('status', 'Anda sudah tercatat hadir.');
        }

        $att->fill(['status' => 'hadir', 'method' => 'mandiri'])->save();

        return back()->with('status', 'Kehadiran berhasil dicatat. Terima kasih!');
    }

    /** Mahasiswa scan QR → /attend/{token}. */
    public function attend(Request $request, string $token): View
    {
        $user = $request->user();
        $input = trim($token);
        // Terima UUID dari QR maupun kode absen pendek (6 karakter) yang diketik manual.
        $record = \App\Models\AttendanceToken::where('token', $input)->first()
            ?? \App\Models\AttendanceToken::where('code', strtoupper($input))->latest()->first();

        if (! $record) {
            return view('attendance.attend', ['ok' => false, 'message' => 'Token absensi tidak valid.']);
        }

        $meeting = $record->meeting()->with('course')->first();

        if ($meeting && $meeting->course->isCompleted()) {
            return view('attendance.attend', ['ok' => false, 'message' => 'Kelas ini sudah selesai (read-only).', 'meeting' => $meeting]);
        }

        if ($meeting && $meeting->isMandiri()) {
            return view('attendance.attend', ['ok' => false, 'message' => 'Pertemuan ini memakai swa-presensi — gunakan tombol "Tandai Hadir" di halaman kelas.', 'meeting' => $meeting]);
        }

        if ($record->isExpired()) {
            return view('attendance.attend', ['ok' => false, 'message' => 'Token absensi sudah kedaluwarsa.', 'meeting' => $meeting]);
        }

        if (! $user->isMahasiswa() || ! $meeting->course->students()->whereKey($user->id)->exists()) {
            return view('attendance.attend', ['ok' => false, 'message' => 'Anda tidak terdaftar di kelas ini.', 'meeting' => $meeting]);
        }

        $att = Attendance::firstOrNew(['meeting_id' => $meeting->id, 'user_id' => $user->id]);
        $already = $att->exists;
        if (! $already) {
            $att->fill(['status' => 'hadir', 'method' => 'qr'])->save();
        }

        return view('attendance.attend', [
            'ok' => true,
            'message' => $already ? 'Anda sudah tercatat hadir sebelumnya.' : 'Kehadiran berhasil dicatat!',
            'meeting' => $meeting,
        ]);
    }

    /** Dosen edit status kehadiran manual untuk satu pertemuan. */
    public function updateStatus(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->ensureCourseOwner($request, $meeting->course);

        $statuses = $request->input('statuses', []); // [user_id => status]
        $enrolledIds = $meeting->course->students()->pluck('users.id')->all();
        $existingByUser = $meeting->attendances()->get()->keyBy('user_id');

        \Illuminate\Support\Facades\DB::transaction(function () use ($meeting, $statuses, $enrolledIds, $existingByUser): void {
            foreach ($statuses as $userId => $status) {
                $uid = (int) $userId;
                if (! in_array($uid, $enrolledIds, true) || ! in_array($status, Attendance::STATUSES, true)) {
                    continue;
                }
                $existing = $existingByUser->get($uid);
                if ($existing && $existing->status === $status) {
                    continue;
                }
                Attendance::updateOrCreate(
                    ['meeting_id' => $meeting->id, 'user_id' => $uid],
                    ['status' => $status, 'method' => 'manual'],
                );
            }
        });

        return back()->with('status', 'Kehadiran diperbarui.');
    }

    /** Ubah/hapus 1 sel kehadiran langsung dari matriks Kehadiran (AJAX). */
    public function quickUpdate(Request $request, Course $course, AttendanceService $service): JsonResponse
    {
        $this->ensureCourseOwner($request, $course);

        $data = $request->validate([
            'meeting_id' => ['required', 'integer', Rule::exists('meetings', 'id')->where('course_id', $course->id)],
            'user_id' => ['required', 'integer'],
            'status' => ['nullable', Rule::in(Attendance::STATUSES)],
        ]);

        $userId = (int) $data['user_id'];
        $meetingId = (int) $data['meeting_id'];

        abort_unless($course->students()->whereKey($userId)->exists(), 422, 'Mahasiswa tidak terdaftar di kelas ini.');

        $status = $data['status'] ?? null;
        if ($status === null || $status === '') {
            Attendance::where('meeting_id', $meetingId)->where('user_id', $userId)->delete();
            $status = null;
        } else {
            Attendance::updateOrCreate(
                ['meeting_id' => $meetingId, 'user_id' => $userId],
                ['status' => $status, 'method' => 'manual'],
            );
        }

        $grid = $service->gridForCourse($course);

        return response()->json([
            'ok' => true,
            'meeting_id' => $meetingId,
            'user_id' => $userId,
            'status' => $status,
            'sessions' => $grid['sessions'],
            'total_meetings' => $grid['total_meetings'],
            'percents' => collect($grid['summary'])->map(fn ($s) => $s['percent'])->all(),
            'recorded' => collect($grid['summary'])->map(fn ($s) => $s['recorded'])->all(),
        ]);
    }

    /** Isi massal satu kolom pertemuan (kosong saja atau semua) langsung dari matriks. */
    public function bulkFill(Request $request, Meeting $meeting, AttendanceService $service): JsonResponse
    {
        $meeting->loadMissing('course');
        $this->ensureCourseOwner($request, $meeting->course);

        $data = $request->validate([
            'status' => ['required', Rule::in(Attendance::STATUSES)],
            'scope' => ['required', Rule::in(['empty', 'all'])],
        ]);

        $enrolledIds = $meeting->course->students()->pluck('users.id')->all();

        \Illuminate\Support\Facades\DB::transaction(function () use ($meeting, $data, $enrolledIds): void {
            if ($data['scope'] === 'empty') {
                $existingIds = $meeting->attendances()->pluck('user_id')->all();
                $targets = array_diff($enrolledIds, $existingIds);
                foreach ($targets as $uid) {
                    Attendance::updateOrCreate(
                        ['meeting_id' => $meeting->id, 'user_id' => $uid],
                        ['status' => $data['status'], 'method' => 'manual'],
                    );
                }
            } else {
                foreach ($enrolledIds as $uid) {
                    Attendance::updateOrCreate(
                        ['meeting_id' => $meeting->id, 'user_id' => $uid],
                        ['status' => $data['status'], 'method' => 'manual'],
                    );
                }
            }
        });

        $grid = $service->gridForCourse($meeting->course);

        return response()->json([
            'ok' => true,
            'meeting_id' => $meeting->id,
            'statuses' => $meeting->attendances()->pluck('status', 'user_id')->all(),
            'sessions' => $grid['sessions'],
            'total_meetings' => $grid['total_meetings'],
            'percents' => collect($grid['summary'])->map(fn ($s) => $s['percent'])->all(),
            'recorded' => collect($grid['summary'])->map(fn ($s) => $s['recorded'])->all(),
        ]);
    }

    /** Hasilkan QR sebagai data-URI SVG. */
    private function qrDataUri(string $data): string
    {
        $result = (new Builder(
            writer: new SvgWriter(),
            data: $data,
            size: 280,
            margin: 10,
        ))->build();

        return $result->getDataUri();
    }
}
