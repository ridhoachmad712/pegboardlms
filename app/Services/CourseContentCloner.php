<?php

namespace App\Services;

use App\Http\Controllers\MeetingController;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\Material;
use App\Models\Meeting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CourseContentCloner
{
    /**
     * Salin tugas atau kuis (beserta berkas instruksi, rubrik, dan soal kuis) ke kelas tujuan.
     */
    public function cloneAssignment(
        Assignment $source,
        Course $targetCourse,
        ?int $targetMeetingId = null,
        bool $publish = false,
    ): Assignment {
        $copiedPaths = [];

        try {
            return DB::transaction(function () use ($source, $targetCourse, $targetMeetingId, $publish, &$copiedPaths) {
                $targetComponentId = $this->resolveTargetComponentId($source, $targetCourse);

                $attributes = [
                    'course_id' => $targetCourse->id,
                    'meeting_id' => $targetMeetingId,
                    'grade_component_id' => $targetComponentId,
                    'title' => $source->title,
                    'description' => $source->description,
                    'grading_guide' => $source->grading_guide,
                    'type' => $source->type,
                    'delivery_mode' => $source->delivery_mode,
                    'external_url' => $source->external_url,
                    'mode' => $source->mode,
                    'group_max' => $source->group_max,
                    'submission_mode' => $source->submission_mode,
                    'deadline' => $source->deadline,
                    'max_score' => $source->max_score,
                    'duration_minutes' => $source->duration_minutes,
                    'published' => $publish,
                ];

                if ($source->hasInstructionFile()) {
                    $disk = Storage::disk('local');
                    if ($disk->exists($source->instruction_file_path)) {
                        $ext = pathinfo($source->instruction_file_path, PATHINFO_EXTENSION);
                        $dest = 'assignment-instructions/'.$targetCourse->id.'/'.Str::uuid().($ext ? '.'.$ext : '');
                        $disk->copy($source->instruction_file_path, $dest);
                        $copiedPaths[] = $dest;

                        $attributes['instruction_file_path'] = $dest;
                        $attributes['instruction_file_name'] = $source->instruction_file_name;
                        $attributes['instruction_file_mime'] = $source->instruction_file_mime;
                        $attributes['instruction_file_size'] = $source->instruction_file_size;
                    }
                }

                $clone = $targetCourse->assignments()->create($attributes);

                foreach ($source->rubricCriteria()->get() as $criterion) {
                    $clone->rubricCriteria()->create([
                        'name' => $criterion->name,
                        'max_points' => $criterion->max_points,
                        'position' => $criterion->position,
                    ]);
                }

                foreach ($source->questions()->get() as $question) {
                    $clone->questions()->create([
                        'question' => $question->question,
                        'type' => $question->type,
                        'options' => $question->options,
                        'correct_answer' => $question->correct_answer,
                        'grading_guide' => $question->grading_guide,
                        'points' => $question->points,
                    ]);
                }

                return $clone;
            });
        } catch (\Throwable $e) {
            foreach ($copiedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Salin pertemuan beserta materi dan tugas/kuis di dalamnya ke kelas tujuan.
     */
    public function cloneMeeting(
        Meeting $source,
        Course $targetCourse,
        bool $includeMaterials = true,
        bool $includeAssignments = true,
        bool $publishAssignments = false,
    ): Meeting {
        $copiedPaths = [];

        try {
            return DB::transaction(function () use (
                $source,
                $targetCourse,
                $includeMaterials,
                $includeAssignments,
                $publishAssignments,
                &$copiedPaths,
            ) {
                $maxMeetings = $targetCourse->targetMeetings();
                $existingNumbers = $targetCourse->meetings()->pluck('number')->all();
                if (count($existingNumbers) >= $maxMeetings) {
                    throw ValidationException::withMessages([
                        'target_course_id' => 'Kelas tujuan sudah mencapai batas maksimal '.$maxMeetings.' pertemuan.',
                    ]);
                }

                $number = $this->pickNextMeetingNumber($source->number, $existingNumbers, $maxMeetings);

                $clone = $targetCourse->meetings()->create([
                    'number' => $number,
                    'topic' => $source->topic,
                    'type' => $source->type,
                    'location' => $source->location,
                    'date' => $source->date,
                    'description' => $source->description,
                ]);

                if ($includeMaterials) {
                    $disk = Storage::disk('local');
                    foreach ($source->materials()->get() as $material) {
                        $path = null;
                        if ($material->isFile() && $material->path && $disk->exists($material->path)) {
                            $ext = pathinfo($material->path, PATHINFO_EXTENSION);
                            $dest = 'materials/'.$targetCourse->id.'/'.Str::uuid().($ext ? '.'.$ext : '');
                            $disk->copy($material->path, $dest);
                            $copiedPaths[] = $dest;
                            $path = $dest;
                        }

                        $clone->materials()->create([
                            'title' => $material->title,
                            'type' => $material->type,
                            'path' => $path,
                            'url' => $material->url,
                            'content' => $material->content,
                            'mime' => $material->mime,
                            'size' => $material->size,
                            'summary' => $material->summary,
                        ]);
                    }
                }

                if ($includeAssignments) {
                    foreach ($source->assignments()->get() as $assignment) {
                        $this->cloneAssignment($assignment, $targetCourse, $clone->id, $publishAssignments);
                    }
                }

                return $clone;
            });
        } catch (\Throwable $e) {
            foreach ($copiedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    private function pickNextMeetingNumber(int $preferred, array $existingNumbers, int $maxMeetings = MeetingController::MAX_MEETINGS): int
    {
        if (! in_array($preferred, $existingNumbers, true)) {
            return $preferred;
        }

        for ($n = 1; $n <= $maxMeetings; $n++) {
            if (! in_array($n, $existingNumbers, true)) {
                return $n;
            }
        }

        return $preferred;
    }

    private function resolveTargetComponentId(Assignment $source, Course $targetCourse): ?int
    {
        if (! $source->grade_component_id) {
            return null;
        }

        $sourceComp = $source->gradeComponent;
        if (! $sourceComp) {
            return null;
        }

        $targetComponents = $targetCourse->gradeComponents()->get();

        $exact = $targetComponents->first(
            fn (GradeComponent $c) => $c->type === $sourceComp->type && $c->name === $sourceComp->name
        );

        return ($exact ?? $targetComponents->firstWhere('type', $sourceComp->type))?->id;
    }
}
