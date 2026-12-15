<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentActivity
{
    /**
     * Gabungkan tindakan akademik mahasiswa dan pembaruan yang belum dibaca.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Course>|null  $preloadedCourses
     * @return array{actions: Collection, updates: Collection, total: int}
     */
    public function forStudent(User $user, ?Collection $preloadedCourses = null): array
    {
        $courses = $preloadedCourses ?? $user->enrolledCourses()
            ->where('courses.status', 'active')
            ->get(['courses.id', 'courses.name']);
        $courseIds = $courses->pluck('id');

        if ($courseIds->isEmpty()) {
            return ['actions' => collect(), 'updates' => collect(), 'total' => 0];
        }

        $assignmentIdsInCourses = Assignment::whereIn('course_id', $courseIds)
            ->where('published', true)
            ->pluck('id');

        $submittedIds = $assignmentIdsInCourses->isEmpty()
            ? collect()
            : $user->submissions()->whereIn('assignment_id', $assignmentIdsInCourses)->pluck('assignment_id');

        $groupSubmittedIds = Assignment::whereIn('course_id', $courseIds)
            ->where('mode', Assignment::MODE_KELOMPOK)
            ->whereHas('groups', fn ($group) => $group
                ->whereHas('members', fn ($members) => $members->whereKey($user->id))
                ->has('submission'))
            ->pluck('id');

        $unreadNotifications = $user->notifications()->unread()
            ->latest()
            ->limit(25)
            ->get();

        $revisionLinks = $unreadNotifications
            ->where('type', 'revision')
            ->pluck('link')
            ->filter()
            ->flip();

        $assignments = Assignment::whereIn('course_id', $courseIds)
            ->where('published', true)
            ->whereNotIn('id', $submittedIds->merge($groupSubmittedIds)->unique())
            ->with('course:id,name')
            ->orderByRaw('deadline IS NULL, deadline ASC')
            ->get()
            ->map(function (Assignment $assignment) use ($revisionLinks) {
                $url = route('assignments.show', $assignment);
                $revision = $revisionLinks->has($url);

                return [
                    'kind' => $revision ? 'revision' : ($assignment->isQuiz() ? 'quiz' : 'assignment'),
                    'title' => $assignment->title,
                    'subtitle' => $assignment->course->name,
                    'meta' => $revision ? 'Perlu dikumpulkan ulang' : ($assignment->deadline?->translatedFormat('d M Y, H:i') ?? 'Tanpa deadline'),
                    'at' => $assignment->deadline,
                    'url' => $url,
                    'urgent' => $revision || ($assignment->deadline && $assignment->deadline->isBefore(now()->addDay())),
                ];
            });

        $todayStart = today()->toDateString();
        $todayEnd = today()->endOfDay()->toDateTimeString();
        $now = now();
        $meetings = Meeting::whereIn('course_id', $courseIds)
            ->with([
                'course:id,name',
                'tokens' => fn ($q) => $q->where('expires_at', '>', $now),
                'attendances' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->where(function ($query) use ($todayStart, $todayEnd, $now) {
                $query->whereBetween('date', [$todayStart, $todayEnd])
                    ->orWhere(fn ($q) => $q->where('attend_opens_at', '<=', $now)
                        ->where(fn ($c) => $c->whereNull('attend_closes_at')->orWhere('attend_closes_at', '>=', $now)))
                    ->orWhereHas('tokens', fn ($tokens) => $tokens->where('expires_at', '>', $now));
            })
            ->get()
            ->filter(fn (Meeting $meeting) => $meeting->attendanceOpen()
                && ! $meeting->attendances->contains(fn ($attendance) => $attendance->status === 'hadir'))
            ->map(fn (Meeting $meeting) => [
                'kind' => 'attendance',
                'title' => 'Absensi Pertemuan '.$meeting->number,
                'subtitle' => $meeting->course->name.' · '.$meeting->topic,
                'meta' => 'Sedang dibuka'.($meeting->attendClosesAt() ? ' hingga '.$meeting->attendClosesAt()->translatedFormat('H:i') : ''),
                'at' => $meeting->attendClosesAt(),
                'url' => route('attendance.index', $meeting->course_id),
                'urgent' => true,
            ]);

        $actions = $meetings->concat($assignments)
            ->sortBy(fn (array $item) => ($item['urgent'] ? '0' : '1').($item['at']?->format('YmdHi') ?? '999999999999'))
            ->values();

        $updates = $unreadNotifications
            ->whereIn('type', ['grade', 'announcement', 'forum', 'revision'])
            ->take(20)
            ->values()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'kind' => $notification->type,
                'title' => $notification->title,
                'subtitle' => $notification->message,
                'meta' => $notification->created_at->diffForHumans(),
                'at' => $notification->created_at,
                'url' => route('notifications.read', $notification),
            ]);

        return [
            'actions' => $actions,
            'updates' => $updates,
            'total' => $actions->count() + $updates->count(),
        ];
    }
}
