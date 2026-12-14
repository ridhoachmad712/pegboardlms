<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InlineAttendanceMatrixTest extends TestCase
{
    use RefreshDatabase;

    private function setupCourse(): array
    {
        $lecturer = User::factory()->activeLecturer()->create();
        $student1 = User::factory()->create(['role' => User::ROLE_MAHASISWA]);
        $student2 = User::factory()->create(['role' => User::ROLE_MAHASISWA]);

        $course = Course::create([
            'user_id' => $lecturer->id,
            'name' => 'Ekonometrika',
            'code' => 'EKO202',
            'semester' => 'Ganjil',
            'year' => 2026,
            'status' => Course::STATUS_ACTIVE,
            'join_code' => Course::generateJoinCode(),
        ]);
        $course->students()->attach([$student1->id, $student2->id]);

        $meeting = $course->meetings()->create([
            'number' => 1,
            'topic' => 'Regresi Sederhana',
            'type' => Meeting::TYPE_TATAP_MUKA,
        ]);

        return [$lecturer, $student1, $student2, $course, $meeting];
    }

    public function test_quick_update_absensi_mengubah_menghapus_dan_menghitung_persen(): void
    {
        [$lecturer, $student1, $student2, $course, $meeting] = $this->setupCourse();
        $otherLecturer = User::factory()->activeLecturer()->create();

        // Set hadir
        $this->actingAs($lecturer)
            ->postJson(route('attendance.quick', $course), [
                'meeting_id' => $meeting->id,
                'user_id' => $student1->id,
                'status' => 'hadir',
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'hadir',
                'sessions' => 1,
            ]);

        $this->assertDatabaseHas('attendances', [
            'meeting_id' => $meeting->id,
            'user_id' => $student1->id,
            'status' => 'hadir',
            'method' => 'manual',
        ]);

        // Update ke izin
        $this->actingAs($lecturer)
            ->postJson(route('attendance.quick', $course), [
                'meeting_id' => $meeting->id,
                'user_id' => $student1->id,
                'status' => 'izin',
            ])
            ->assertOk()
            ->assertJson(['status' => 'izin']);

        $this->assertDatabaseHas('attendances', [
            'meeting_id' => $meeting->id,
            'user_id' => $student1->id,
            'status' => 'izin',
        ]);

        // Hapus status (null)
        $this->actingAs($lecturer)
            ->postJson(route('attendance.quick', $course), [
                'meeting_id' => $meeting->id,
                'user_id' => $student1->id,
                'status' => null,
            ])
            ->assertOk()
            ->assertJson(['status' => null, 'sessions' => 0]);

        $this->assertDatabaseMissing('attendances', [
            'meeting_id' => $meeting->id,
            'user_id' => $student1->id,
        ]);

        // Keamanan: non-pemilik dan mahasiswa ditolak (403)
        $this->actingAs($otherLecturer)
            ->postJson(route('attendance.quick', $course), [
                'meeting_id' => $meeting->id,
                'user_id' => $student2->id,
                'status' => 'hadir',
            ])
            ->assertForbidden();

        $this->actingAs($student1)
            ->postJson(route('attendance.quick', $course), [
                'meeting_id' => $meeting->id,
                'user_id' => $student1->id,
                'status' => 'hadir',
            ])
            ->assertForbidden();
    }

    public function test_bulk_fill_kolom_mengisi_kosong_saja_dan_semua(): void
    {
        [$lecturer, $student1, $student2, $course, $meeting] = $this->setupCourse();

        Attendance::create([
            'meeting_id' => $meeting->id,
            'user_id' => $student1->id,
            'status' => 'alpa',
            'method' => 'manual',
        ]);

        // Kosong -> Hadir tidak boleh menimpa alpa milik student1
        $this->actingAs($lecturer)
            ->postJson(route('attendance.bulk', $meeting), [
                'status' => 'hadir',
                'scope' => 'empty',
            ])
            ->assertOk()
            ->assertJsonPath('statuses.'.$student1->id, 'alpa')
            ->assertJsonPath('statuses.'.$student2->id, 'hadir');

        // Semua -> Hadir menimpa semua mahasiswa terdaftar
        $this->actingAs($lecturer)
            ->postJson(route('attendance.bulk', $meeting), [
                'status' => 'hadir',
                'scope' => 'all',
            ])
            ->assertOk()
            ->assertJsonPath('statuses.'.$student1->id, 'hadir')
            ->assertJsonPath('statuses.'.$student2->id, 'hadir');
    }

    public function test_halaman_matriks_menampilkan_tombol_interaktif_saat_aktif_dan_read_only_saat_selesai(): void
    {
        [$lecturer, $student1, , $course, $meeting] = $this->setupCourse();

        $this->actingAs($lecturer)
            ->get(route('attendance.index', $course))
            ->assertOk()
            ->assertSee('att-cell-btn')
            ->assertSee(route('attendance.quick', $course));

        $course->update(['status' => Course::STATUS_COMPLETED]);

        $this->actingAs($lecturer)
            ->get(route('attendance.index', $course))
            ->assertOk()
            ->assertDontSee('att-cell-btn')
            ->assertDontSee(route('attendance.quick', $course));
    }
}
