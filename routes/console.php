<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat tugas H-1 setiap hari pukul 07.00 WITA
Schedule::command('lms:send-reminders')
    ->dailyAt('07:00')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();

// Backup database harian pukul 02.00 WITA
Schedule::command('lms:backup-db')
    ->dailyAt('02:00')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();

// Bersihkan token absensi kedaluwarsa (> 7 hari) dan log aktivitas lama (> 180 hari)
Schedule::call(function () {
    \App\Models\AttendanceToken::where('expires_at', '<', now()->subDays(7))->delete();
    \App\Models\ActivityLog::where('created_at', '<', now()->subDays(180))->delete();
})
    ->name('lms:prune-old-records')
    ->dailyAt('02:30')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();

// Reset data demo harian pukul 03.00 WITA (hanya aktif di instance DEMO_MODE=true)
if (config('demo.enabled')) {
    Schedule::command('lms:demo-reset --force')
        ->dailyAt('03:00')
        ->timezone('Asia/Makassar')
        ->withoutOverlapping();
}
