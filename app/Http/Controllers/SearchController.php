<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Announcement;
use App\Models\ForumThread;
use App\Models\Material;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $user = $request->user();

        $types = ['all', 'courses', 'assignments', 'materials', 'meetings', 'announcements', 'forum', 'students'];
        $type = in_array($request->query('type'), $types, true) ? $request->query('type') : 'all';

        $courseQuery = $user->isDosen() ? $user->teachingCourses() : $user->enrolledCourses();
        $accessibleCourses = (clone $courseQuery)->orderBy('name')->get(['courses.id', 'courses.name']);
        $courseId = $request->integer('course') ?: null;
        if ($courseId && ! $accessibleCourses->contains('id', $courseId)) {
            $courseId = null;
        }

        $res = $this->runScopedSearch($user, $q, $type, $courseId, 10);

        return view('search.index', array_merge($res, compact(
            'q', 'type', 'courseId', 'accessibleCourses'
        )));
    }

    /** Hasil cepat JSON untuk Command Palette (Ctrl+K / '/'). */
    public function quick(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $user = $request->user();

        if ($q === '') {
            return response()->json(['results' => []]);
        }

        $res = $this->runScopedSearch($user, $q, 'all', null, 4);
        $items = [];

        foreach ($res['courses'] as $c) {
            $items[] = [
                'group' => 'Kelas',
                'label' => $c->name,
                'meta' => $c->code.($c->class_name ? ' · '.$c->class_name : ''),
                'url' => route('courses.show', $c),
                'badge' => 'Kelas',
            ];
        }
        foreach ($res['assignments'] as $a) {
            $items[] = [
                'group' => 'Tugas & Kuis',
                'label' => $a->title,
                'meta' => $a->course->name.($a->isQuiz() ? ' · Kuis' : ' · Tugas'),
                'url' => route('assignments.show', $a),
                'badge' => $a->isQuiz() ? 'Kuis' : 'Tugas',
            ];
        }
        foreach ($res['materials'] as $m) {
            $items[] = [
                'group' => 'Materi',
                'label' => $m->title,
                'meta' => $m->meeting->course->name.' · P'.$m->meeting->number,
                'url' => $m->isText()
                    ? route('courses.materials', $m->meeting->course).'#meeting-materials-'.$m->meeting_id
                    : route('materials.preview', $m),
                'badge' => 'Materi',
            ];
        }
        foreach ($res['meetings'] as $mt) {
            $items[] = [
                'group' => 'Pertemuan',
                'label' => 'P'.$mt->number.' — '.$mt->topic,
                'meta' => $mt->course->name,
                'url' => route('courses.show', $mt->course),
                'badge' => 'Pertemuan',
            ];
        }
        foreach ($res['students'] as $s) {
            $items[] = [
                'group' => 'Mahasiswa',
                'label' => $s->name,
                'meta' => ($s->nim_nip ?: $s->email),
                'url' => route('search', ['q' => $q, 'type' => 'students']),
                'badge' => 'Mhs',
            ];
        }

        return response()->json(['results' => array_slice($items, 0, 12)]);
    }

    private function runScopedSearch(User $user, string $q, string $type, ?int $courseId, int $limit): array
    {
        $courses = collect();
        $assignments = collect();
        $students = collect();
        $materials = collect();
        $meetings = collect();
        $announcements = collect();
        $threads = collect();

        if ($q === '') {
            return compact('courses', 'assignments', 'students', 'materials', 'meetings', 'announcements', 'threads');
        }

        $courseQuery = $user->isDosen() ? $user->teachingCourses() : $user->enrolledCourses();
        $like = '%'.$q.'%';

        $scopedCourseQuery = (clone $courseQuery)->when($courseId, fn ($query) => $query->whereKey($courseId));
        $courses = (clone $scopedCourseQuery)
            ->when($type !== 'all' && $type !== 'courses', fn ($query) => $query->whereRaw('1 = 0'))
            ->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('code', 'like', $like))
            ->limit($limit)->get();

        $courseIds = (clone $scopedCourseQuery)->pluck('courses.id');

        $assignments = Assignment::whereIn('course_id', $courseIds)
            ->when(! $user->isDosen(), fn ($query) => $query->where('published', true))
            ->when($type !== 'all' && $type !== 'assignments', fn ($query) => $query->whereRaw('1 = 0'))
            ->where('title', 'like', $like)
            ->with('course')
            ->limit($limit)->get();

        $meetings = Meeting::whereIn('course_id', $courseIds)
            ->when($type !== 'all' && $type !== 'meetings', fn ($query) => $query->whereRaw('1 = 0'))
            ->where(fn ($query) => $query->where('topic', 'like', $like)->orWhere('description', 'like', $like))
            ->with('course')->limit($limit)->get();

        $materials = Material::whereHas('meeting', fn ($query) => $query->whereIn('course_id', $courseIds)
            ->when(! $user->isDosen(), fn ($query) => $query->where(fn ($d) => $d->whereNull('date')->orWhereDate('date', '<=', today()))))
            ->when($type !== 'all' && $type !== 'materials', fn ($query) => $query->whereRaw('1 = 0'))
            ->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('content', 'like', $like))
            ->with('meeting.course')->limit($limit)->get();

        if ($type === 'all' || $type === 'announcements') {
            $announcements = Announcement::whereIn('course_id', $courseIds)
                ->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('content', 'like', $like))
                ->with('course')->limit($limit)->get();
        }

        if ($type === 'all' || $type === 'forum') {
            $threads = ForumThread::whereIn('course_id', $courseIds)
                ->where(fn ($query) => $query->where('title', 'like', $like)->orWhere('content', 'like', $like))
                ->with('course')->limit($limit)->get();
        }

        if ($user->isDosen() && ($type === 'all' || $type === 'students')) {
            $students = User::where('role', User::ROLE_MAHASISWA)
                ->whereIn('id', function ($sub) use ($courseIds) {
                    $sub->select('user_id')->from('enrollments')->whereIn('course_id', $courseIds);
                })
                ->where(fn ($x) => $x->where('name', 'like', $like)
                    ->orWhere('nim_nip', 'like', $like)
                    ->orWhere('email', 'like', $like))
                ->orderByNim()
                ->limit($limit)->get();
        }

        return compact('courses', 'assignments', 'students', 'materials', 'meetings', 'announcements', 'threads');
    }
}
