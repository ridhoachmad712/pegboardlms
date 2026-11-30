<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Submission;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Ekstraksi teks dari berkas tugas/instruksi (PDF, DOCX, PPTX, XLSX, TXT, CSV)
 * untuk keperluan penilaian berbantuan AI.
 */
class DocumentTextExtractor
{
    /**
     * Ekstrak teks dari sebuah path pada disk local.
     * Mengembalikan null bila format tidak didukung atau gagal dibaca.
     */
    public static function fromLocalDisk(?string $relativePath, ?string $originalName = null): ?string
    {
        if (! $relativePath) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($relativePath)) {
            return null;
        }

        $fullPath = $disk->path($relativePath);
        if (! is_file($fullPath)) {
            return null;
        }

        $ext = strtolower(pathinfo($originalName ?: $relativePath, PATHINFO_EXTENSION));

        try {
            $text = match ($ext) {
                'pdf' => self::extractPdf($fullPath),
                'docx' => self::extractDocx($fullPath),
                'pptx' => self::extractPptx($fullPath),
                'xlsx' => self::extractXlsx($fullPath),
                'txt', 'csv', 'md' => self::extractPlainText($fullPath),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }

        $text = trim((string) $text);

        return $text !== '' ? $text : null;
    }

    /**
     * Kumpulkan seluruh isi jawaban mahasiswa (teks langsung + berkas slot 1 & 2).
     *
     * @return array{text: string, sources: list<string>, unreadable: list<string>}
     */
    public static function extractSubmission(Submission $submission): array
    {
        $parts = [];
        $sources = [];
        $unreadable = [];

        if (filled($submission->answer_text)) {
            $parts[] = "=== Jawaban Teks ===\n".trim((string) $submission->answer_text);
            $sources[] = 'Jawaban teks';
        }

        foreach ($submission->filePaths() as $slot => $path) {
            $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION) ?: 'BERKAS');
            $label = "Berkas {$slot} ({$ext})";
            $extracted = self::fromLocalDisk($path);

            if ($extracted !== null) {
                $parts[] = "=== {$label} ===\n".$extracted;
                $sources[] = $label;
            } else {
                $unreadable[] = $label;
            }
        }

        return [
            'text' => implode("\n\n", $parts),
            'sources' => $sources,
            'unreadable' => $unreadable,
        ];
    }

    /** Ekstrak teks lampiran instruksi dosen (bila ada dan terbaca). */
    public static function extractAssignmentInstruction(Assignment $assignment): ?string
    {
        if (! $assignment->hasInstructionFile()) {
            return null;
        }

        return self::fromLocalDisk($assignment->instruction_file_path, $assignment->instruction_file_name);
    }

    private static function extractPdf(string $fullPath): ?string
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($fullPath);

        return $pdf->getText();
    }

    private static function extractDocx(string $fullPath): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($fullPath) !== true) {
            return null;
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false) {
                return null;
            }

            $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>', '<w:cr/>'], "\n", $xml);
            $xml = str_replace(['</w:tc>', '<w:tab/>'], "\t", $xml);

            return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
        } finally {
            $zip->close();
        }
    }

    private static function extractPptx(string $fullPath): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($fullPath) !== true) {
            return null;
        }

        try {
            $slideNames = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name && preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
                    $slideNames[(int) $m[1]] = $name;
                }
            }

            if (empty($slideNames)) {
                return null;
            }

            ksort($slideNames);
            $slides = [];
            foreach ($slideNames as $num => $name) {
                $xml = $zip->getFromName($name);
                if ($xml === false) {
                    continue;
                }
                $xml = str_replace(['</a:p>', '<a:br/>'], "\n", $xml);
                $text = trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                if ($text !== '') {
                    $slides[] = "[Slide {$num}]\n".$text;
                }
            }

            return implode("\n\n", $slides);
        } finally {
            $zip->close();
        }
    }

    private static function extractXlsx(string $fullPath): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($fullPath) !== true) {
            return null;
        }

        try {
            $shared = [];
            if (($sharedXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $dom = @simplexml_load_string($sharedXml);
                if ($dom && isset($dom->si)) {
                    foreach ($dom->si as $si) {
                        if (isset($si->t)) {
                            $shared[] = (string) $si->t;
                        } else {
                            $buf = '';
                            foreach ($si->r ?? [] as $r) {
                                $buf .= (string) ($r->t ?? '');
                            }
                            $shared[] = $buf;
                        }
                    }
                }
            }

            $sheets = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name && preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $name, $m)) {
                    $sheets[(int) $m[1]] = $name;
                }
            }
            ksort($sheets);

            $out = [];
            foreach ($sheets as $num => $name) {
                $xml = $zip->getFromName($name);
                $dom = $xml ? @simplexml_load_string($xml) : false;
                if (! $dom || ! isset($dom->sheetData->row)) {
                    continue;
                }
                $rows = [];
                foreach ($dom->sheetData->row as $row) {
                    $cells = [];
                    foreach ($row->c as $c) {
                        $type = (string) ($c['t'] ?? '');
                        $val = (string) ($c->v ?? '');
                        if ($type === 's' && isset($shared[(int) $val])) {
                            $cells[] = $shared[(int) $val];
                        } elseif ($type === 'inlineStr') {
                            $cells[] = (string) ($c->is->t ?? '');
                        } elseif ($val !== '') {
                            $cells[] = $val;
                        }
                    }
                    if (! empty($cells)) {
                        $rows[] = implode("\t", $cells);
                    }
                }
                if (! empty($rows)) {
                    $out[] = "[Sheet {$num}]\n".implode("\n", array_slice($rows, 0, 200));
                }
            }

            return implode("\n\n", $out);
        } finally {
            $zip->close();
        }
    }

    private static function extractPlainText(string $fullPath): ?string
    {
        $raw = @file_get_contents($fullPath, false, null, 0, 200000);
        if ($raw === false || $raw === '') {
            return null;
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }

        return $raw;
    }
}
