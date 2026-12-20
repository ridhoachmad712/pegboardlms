<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

#[Fillable(['user_id', 'name', 'code', 'class_name', 'join_code', 'semester', 'year', 'description', 'status', 'default_meeting_type', 'target_meetings'])]
class Course extends Model
{
    /** @use HasFactory<\Database\Factories\CourseFactory> */
    use HasFactory;
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';

    public const DEFAULT_TARGET_MEETINGS = 16;

    /** @deprecated pakai STATUS_COMPLETED */
    public const STATUS_ARCHIVED = self::STATUS_COMPLETED;

    protected function casts(): array
    {
        return [
            'target_meetings' => 'integer',
        ];
    }

    /** Target jumlah pertemuan keseluruhan kelas (default 16 bila belum diatur). */
    public function targetMeetings(): int
    {
        $value = (int) ($this->target_meetings ?? self::DEFAULT_TARGET_MEETINGS);

        return max(1, $value > 0 ? $value : self::DEFAULT_TARGET_MEETINGS);
    }

    /** Kode gabung unik (6 karakter, tanpa karakter ambigu). */
    public static function generateJoinCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::withTrashed()->where('join_code', $code)->exists());

        return $code;
    }

    protected static function booted(): void
    {
        static::forceDeleting(function (Course $course) {
            foreach ($course->meetings()->with('materials')->get() as $meeting) {
                foreach ($meeting->materials as $material) {
                    if ($material->path) {
                        Storage::disk('local')->delete($material->path);
                    }
                }
            }

            foreach ($course->assignments()->with(['groups', 'submissions'])->get() as $assignment) {
                foreach ($assignment->submissions as $sub) {
                    if ($paths = array_values($sub->filePaths())) {
                        Storage::disk('local')->delete($paths);
                    }
                }
                $assignment->groups()->each(function (AssignmentGroup $group) {
                    $group->members()->detach();
                    $group->delete();
                });
                if ($assignment->instruction_file_path) {
                    Storage::disk('local')->delete($assignment->instruction_file_path);
                }
            }
        });
    }

    /** Dosen pengampu. */
    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Mahasiswa yang terdaftar. */
    public function students(): BelongsToMany
    {
        // Semua daftar peserta (absen, tugas, nilai, ekspor) urut NIM.
        return $this->belongsToMany(User::class, 'enrollments', 'course_id', 'user_id')
            ->withTimestamps()
            ->withPivot('enrolled_at')
            ->orderByNim();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->orderBy('number');
    }

    public function gradeComponents(): HasMany
    {
        return $this->hasMany(GradeComponent::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class)->latest();
    }

    /** Semua submission di kelas ini (lewat assignments) — untuk hitung yang perlu dinilai. */
    public function submissions(): HasManyThrough
    {
        return $this->hasManyThrough(Submission::class, Assignment::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class)->latest();
    }

    public function forumThreads(): HasMany
    {
        return $this->hasMany(ForumThread::class);
    }

    public function syllabus(): HasOne
    {
        return $this->hasOne(Syllabus::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /** Kelas selesai = terkunci (read-only). */
    public function isLocked(): bool
    {
        return $this->isCompleted();
    }

    /** @deprecated pakai isCompleted() */
    public function isArchived(): bool
    {
        return $this->isCompleted();
    }

    /** Warna aksen deterministik (nama ramp Tabler) berdasarkan nama kelas. */
    public function color(): string
    {
        $colors = ['blue', 'azure', 'indigo', 'purple', 'pink', 'teal', 'green', 'cyan', 'orange'];

        return $colors[abs(crc32($this->name)) % count($colors)];
    }
}
