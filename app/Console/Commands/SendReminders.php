<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Course;
use App\Notifications\ReminderTugas;
use App\Services\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class SendReminders extends Command
{
    protected $signature = 'lms:send-reminders';

    protected $description = 'Kirim pengingat H-1 (lonceng in-app + email) untuk tugas/kuis yang belum dikumpulkan';

    public function handle(): int
    {
        $emailEnabled = \App\Models\Setting::bool('email_enabled', true);

        // Tugas dengan deadline besok (rentang hari) hanya pada kelas aktif
        $start = now()->addDay()->startOfDay();
        $end = now()->addDay()->endOfDay();

        $assignments = Assignment::where('published', true)
            ->whereBetween('deadline', [$start, $end])
            ->whereHas('course', fn ($q) => $q->where('status', Course::STATUS_ACTIVE))
            ->with('course.students', 'submissions', 'groups.members')
            ->get();

        $inApp = 0;
        $email = 0;

        foreach ($assignments as $assignment) {
            // Hanya submission yang benar-benar sudah dikumpulkan (bukan kuis yang baru dimulai)
            $completedSubs = $assignment->submissions->whereNotNull('submitted_at');
            $submittedIds = $completedSubs->pluck('user_id');

            // Tugas kelompok: seluruh anggota kelompok yang sudah mengumpulkan dianggap selesai
            if ($assignment->isGroup()) {
                $submittedGroupIds = $completedSubs->pluck('assignment_group_id')->filter()->all();
                if (! empty($submittedGroupIds)) {
                    $groupMemberIds = $assignment->groups
                        ->whereIn('id', $submittedGroupIds)
                        ->flatMap(fn ($group) => $group->members->pluck('id'));
                    $submittedIds = $submittedIds->merge($groupMemberIds)->unique();
                }
            }

            $pending = $assignment->course->students->whereNotIn('id', $submittedIds->all());

            if ($pending->isEmpty()) {
                continue;
            }

            $link = route('assignments.show', $assignment);
            $alreadyRemindedIds = \App\Models\Notification::where('type', 'reminder')
                ->where('link', $link)
                ->where('created_at', '>=', today()->startOfDay())
                ->whereIn('user_id', $pending->pluck('id'))
                ->pluck('user_id')
                ->flip();

            $toRemind = $pending->reject(fn ($student) => $alreadyRemindedIds->has($student->id));
            if ($toRemind->isEmpty()) {
                continue;
            }

            // Notifikasi in-app (lonceng) untuk semua yang belum mengumpulkan & belum diingatkan hari ini
            foreach ($toRemind as $student) {
                Notifier::toUser(
                    $student,
                    'reminder',
                    'Pengingat: tugas berakhir besok',
                    $assignment->title.' — '.$assignment->course->name.'. Segera kumpulkan sebelum deadline.',
                    $link,
                );
            }
            $inApp += $toRemind->count();

            // Email hanya bila diaktifkan & mahasiswa tidak menonaktifkan email
            if ($emailEnabled) {
                $recipients = $toRemind->where('email_notifications', true);
                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new ReminderTugas($assignment));
                    $email += $recipients->count();
                }
            }
        }

        $this->info("Reminder {$assignments->count()} tugas: {$inApp} notifikasi in-app, {$email} email.");

        return self::SUCCESS;
    }
}
