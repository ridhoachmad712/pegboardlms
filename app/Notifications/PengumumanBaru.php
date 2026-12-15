<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PengumumanBaru extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public Announcement $announcement) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->announcement;
        $course = $a->course;
        $courseName = $course?->name ?? 'Mata Kuliah';

        $mail = (new MailMessage())
            ->subject('Pengumuman: '.$a->title)
            ->greeting('Halo '.$notifiable->name)
            ->line('Ada pengumuman baru di kelas **'.$courseName.'**:')
            ->line('**'.$a->title.'**')
            ->line($a->content);

        if ($course) {
            $mail->action('Lihat Pengumuman', route('announcements.index', $course));
        }

        return $mail;
    }
}
