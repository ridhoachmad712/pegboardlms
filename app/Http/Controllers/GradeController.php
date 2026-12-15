<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksCourseAccess;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Services\GradeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GradeController extends Controller
{
    use ChecksCourseAccess;

    public function index(Request $request, Course $course, GradeCalculator $calc): View
    {
        $this->ensureCourseAccess($request, $course);
        $user = $request->user();

        if ($user->isMahasiswa()) {
            $data = $calc->forStudent($course, $user);

            return view('grades.mahasiswa', [
                'course' => $course,
                'components' => $data['components'],
                'row' => $data['row'],
                'breakdown' => $data['breakdown'],
            ]);
        }

        // 7 komponen standar dibuat otomatis saat kelas belum punya komponen
        // (bobot 0 dulu; dosen tinggal atur bobot & hapus yang tak perlu).
        if (! \App\Support\Monitoring::active($request) && ! $course->isCompleted() && $course->gradeComponents()->doesntExist()) {
            $this->seedStandardComponents($course);
        }

        $data = $calc->forCourse($course);

        // Peringatan alur (#2): tugas dinilai tapi tidak ditautkan ke komponen apa pun
        $unlinkedAssignments = $course->assignments()
            ->whereNull('grade_component_id')
            ->whereHas('submissions', fn ($q) => $q->whereNotNull('score'))
            ->get(['id', 'title', 'type']);

        return view('grades.dosen', [
            'course' => $course,
            'components' => $data['components'],
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'autoComponentIds' => $data['autoComponentIds'],
            'unlinkedGraded' => $unlinkedAssignments->count(),
            'unlinkedAssignments' => $unlinkedAssignments,
        ]);
    }

    /** Buat 7 komponen standar dengan bobot 0 (urut sesuai daftar tipe). */
    private function seedStandardComponents(Course $course): void
    {
        foreach (GradeComponent::TYPES as $type => $label) {
            $course->gradeComponents()->create([
                'name' => $label,
                'type' => $type,
                'weight' => 0,
            ]);
        }
    }

    /** Simpan nilai manual untuk komponen tanpa tugas online (mis. UTS/UAS kertas). */
    public function saveManual(Request $request, Course $course): RedirectResponse
    {
        $this->ensureCourseOwner($request, $course);

        $componentIds = $course->gradeComponents()->pluck('id')->all();
        $studentIds = $course->students()->pluck('users.id')->all();

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $componentIds, $studentIds): void {
            // Semua komponen boleh diisi manual. Untuk komponen otomatis, nilai yang
            // diisi menjadi OVERRIDE (mengalahkan hitungan); dikosongkan = kembali otomatis.
            foreach ((array) $request->input('scores', []) as $cid => $perStudent) {
                $cid = (int) $cid;
                if (! in_array($cid, $componentIds) || ! is_array($perStudent)) {
                    continue;
                }

                foreach ($perStudent as $uid => $val) {
                    $uid = (int) $uid;
                    if (! in_array($uid, $studentIds)) {
                        continue;
                    }

                    $val = trim((string) $val);
                    if ($val === '') {
                        GradeScore::where('grade_component_id', $cid)->where('user_id', $uid)->delete();

                        continue;
                    }

                    GradeScore::updateOrCreate(
                        ['grade_component_id' => $cid, 'user_id' => $uid],
                        ['score' => max(0, min(100, (float) $val))],
                    );
                }
            }
        });

        return back()->with('status', 'Nilai manual tersimpan.');
    }
}
