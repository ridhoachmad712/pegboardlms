<?php

namespace App\Exports;

use App\Models\Course;
use App\Services\AttendanceService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AbsensiExport implements FromArray, WithHeadings, WithStyles, ShouldAutoSize, WithTitle
{
    private array $grid;

    private const LETTER = ['hadir' => 'H', 'izin' => 'I', 'sakit' => 'S', 'alpa' => 'A'];

    public function __construct(private Course $course)
    {
        $this->grid = (new AttendanceService())->gridForCourse($course);
    }

    public function title(): string
    {
        return 'Absensi';
    }

    public function headings(): array
    {
        $cols = ['NIM', 'Nama'];
        foreach ($this->grid['meetings'] as $m) {
            $cols[] = 'P'.$m->number;
        }
        $cols[] = 'Hadir';
        $cols[] = 'Jumlah';
        $cols[] = '%';

        return $cols;
    }

    public function array(): array
    {
        $rows = [];
        $totalMeetings = $this->grid['total_meetings'] ?? $this->grid['meetings']->count();
        foreach ($this->grid['students'] as $s) {
            $line = [$this->safeCell($s->nim_nip), $this->safeCell($s->name)];
            foreach ($this->grid['meetings'] as $m) {
                $status = $this->grid['matrix'][$s->id][$m->id] ?? null;
                $line[] = $status ? (self::LETTER[$status] ?? '-') : '-';
            }
            $sum = $this->grid['summary'][$s->id];
            $line[] = $sum['hadir'].'/'.$sum['sessions'];
            $line[] = ($sum['recorded'] ?? 0).'/'.$totalMeetings;
            $line[] = is_null($sum['percent']) ? '-' : $sum['percent'].'%';
            $rows[] = $line;
        }

        return $rows;
    }

    private function safeCell(?string $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    public function styles(Worksheet $sheet): array
    {
        $range = 'A1:'.$sheet->getHighestColumn().'1';
        $sheet->getStyle($range)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('206BC4');
        $sheet->getStyle($range)->getFont()->getColor()->setRGB('FFFFFF');

        return [1 => ['font' => ['bold' => true]]];
    }
}
