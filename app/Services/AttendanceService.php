<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\Meeting;
use Illuminate\Support\Collection;

class AttendanceService
{
    /**
     * Grid kehadiran satu kelas: mahasiswa × pertemuan.
     *
     * @return array{meetings: Collection, students: Collection, matrix: array, summary: array, sessions: int, total_meetings: int}
     */
    public function gridForCourse(Course $course): array
    {
        $meetings = $course->meetings()->orderBy('number')->get();
        $students = $course->students()->get();
        $totalMeetings = $meetings->count();

        $records = Attendance::whereIn('meeting_id', $meetings->pluck('id'))->get();

        // pertemuan yang sudah memiliki sesi absensi
        $sessionMeetingIds = $records->pluck('meeting_id')->unique();
        $sessions = $sessionMeetingIds->count();

        // matrix[user_id][meeting_id] = status
        $matrix = [];
        foreach ($records as $r) {
            $matrix[$r->user_id][$r->meeting_id] = $r->status;
        }

        $summary = [];
        foreach ($students as $s) {
            $hadir = 0;
            foreach ($sessionMeetingIds as $mid) {
                $status = $matrix[$s->id][$mid] ?? 'alpa';
                if ($status === 'hadir') {
                    $hadir++;
                }
            }
            $recorded = 0;
            foreach ($meetings as $m) {
                if (! empty($matrix[$s->id][$m->id])) {
                    $recorded++;
                }
            }
            $summary[$s->id] = [
                'hadir' => $hadir,
                'recorded' => $recorded,
                'sessions' => $sessions,
                'total_meetings' => $totalMeetings,
                'percent' => $sessions > 0 ? round($hadir / $sessions * 100, 1) : null,
            ];
        }

        return [
            'meetings' => $meetings,
            'students' => $students,
            'matrix' => $matrix,
            'summary' => $summary,
            'sessions' => $sessions,
            'total_meetings' => $totalMeetings,
        ];
    }

    /** Persentase kehadiran satu mahasiswa di satu kelas (tanpa memuat seluruh grid). */
    public function studentPercent(Course $course, int $studentId): ?float
    {
        return $this->studentPercentsForCourses([$course->id], $studentId)[$course->id] ?? null;
    }

    /**
     * Persentase kehadiran satu mahasiswa untuk banyak kelas sekaligus (2 query).
     *
     * @param  iterable<int>  $courseIds
     * @return array<int, float|null>
     */
    public function studentPercentsForCourses(iterable $courseIds, int $studentId): array
    {
        $ids = collect($courseIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (empty($ids)) {
            return [];
        }

        $sessionsByCourse = Meeting::whereIn('meetings.course_id', $ids)
            ->join('attendances', 'meetings.id', '=', 'attendances.meeting_id')
            ->groupBy('meetings.course_id')
            ->selectRaw('meetings.course_id, COUNT(DISTINCT attendances.meeting_id) as sessions')
            ->pluck('sessions', 'course_id');

        $hadirByCourse = Meeting::whereIn('meetings.course_id', $ids)
            ->join('attendances', 'meetings.id', '=', 'attendances.meeting_id')
            ->where('attendances.user_id', $studentId)
            ->where('attendances.status', 'hadir')
            ->groupBy('meetings.course_id')
            ->selectRaw('meetings.course_id, COUNT(DISTINCT attendances.meeting_id) as hadir')
            ->pluck('hadir', 'course_id');

        $result = [];
        foreach ($ids as $courseId) {
            $sessions = (int) ($sessionsByCourse[$courseId] ?? 0);
            $hadir = (int) ($hadirByCourse[$courseId] ?? 0);
            $result[$courseId] = $sessions > 0 ? round($hadir / $sessions * 100, 1) : null;
        }

        return $result;
    }
}
