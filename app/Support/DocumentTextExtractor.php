<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Submission;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Ekstraksi isi berkas tugas/instruksi (PDF digital & hasil scan, DOCX, PPTX, XLSX,
 * TXT/CSV, gambar JPG/PNG, serta arsip ZIP) untuk penilaian berbantuan AI.
 */
class DocumentTextExtractor
{
    /** Batas ukuran berkas tunggal untuk pengiriman multimodal Base64 (10 MB). */
    public const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    /** Batas ukuran gambar tunggal (4 MB — kompatibel dengan batas Anthropic). */
    public const MAX_IMAGE_BYTES = 4 * 1024 * 1024;

    /** Batas akumulasi ukuran seluruh lampiran biner dalam satu request (12 MB). */
    public const MAX_TOTAL_ATTACHMENT_BYTES = 12 * 1024 * 1024;

    /** Batas jumlah lampiran visual (gambar / PDF scan) per pengumpulan. */
    public const MAX_ATTACHMENTS = 4;

    /** Batas entri XML tak-terkompresi Office (anti ZIP bomb, 20 MB). */
    private const MAX_OFFICE_XML_BYTES = 20 * 1024 * 1024;

    private const IMAGE_MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    private const TEXT_EXTENSIONS = [
        'txt', 'csv', 'md', 'json', 'xml', 'sql', 'py', 'php', 'js', 'ts', 'html', 'css', 'java', 'c', 'cpp',
    ];

    /**
     * Ekstrak teks dari sebuah path pada disk local.
     * Mengembalikan null bila format hanya berupa visual/gambar atau gagal dibaca sebagai teks.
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

        return self::extractTextFromFile($fullPath, $ext);
    }

    /**
     * Kumpulkan seluruh isi jawaban mahasiswa: teks langsung, teks dokumen, isi ZIP,
     * serta lampiran visual (gambar JPG/PNG & PDF hasil scan/minim teks) untuk AI Vision.
     *
     * @return array{
     *   text: string,
     *   attachments: list<array{mime_type: string, data: string, filename: string, label: string}>,
     *   sources: list<string>,
     *   unreadable: list<string>
     * }
     */
    public static function extractSubmission(Submission $submission): array
    {
        $parts = [];
        $attachments = [];
        $sources = [];
        $unreadable = [];

        if (filled($submission->answer_text)) {
            $parts[] = "=== Jawaban Teks ===\n".trim((string) $submission->answer_text);
            $sources[] = 'Jawaban teks';
        }

        $disk = Storage::disk('local');

        foreach ($submission->filePaths() as $slot => $path) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $extUpper = strtoupper($ext ?: 'BERKAS');
            $label = "Berkas {$slot} ({$extUpper})";

            if (! $disk->exists($path) || ! is_file($fullPath = $disk->path($path))) {
                $unreadable[] = "{$label} [berkas tidak ditemukan]";

                continue;
            }

            $filename = basename($path);

            // 1. Gambar (JPG/PNG/WEBP) -> kirim langsung ke AI Vision
            if (isset(self::IMAGE_MIMES[$ext])) {
                if (self::appendAttachment($attachments, $fullPath, self::IMAGE_MIMES[$ext], $filename, $label, $unreadable)) {
                    $parts[] = "=== {$label} ===\n[Gambar jawaban mahasiswa dilampirkan secara visual untuk diperiksa AI]";
                    $sources[] = $label;
                }

                continue;
            }

            // 2. PDF -> ekstrak teks digital terlebih dahulu; bila hasil scan / minim teks (< 40 huruf), lampirkan PDF asli ke AI Vision
            if ($ext === 'pdf') {
                $pdfText = self::extractTextFromFile($fullPath, 'pdf');
                $alphaLen = mb_strlen((string) preg_replace('/\s+/u', '', (string) $pdfText));

                if ($pdfText !== null && $alphaLen >= 40) {
                    $parts[] = "=== {$label} ===\n".$pdfText;
                    $sources[] = $label;
                } elseif (self::appendAttachment($attachments, $fullPath, 'application/pdf', $filename, $label, $unreadable)) {
                    $note = $pdfText ? "\nCuplikan teks terbaca:\n".$pdfText : '';
                    $parts[] = "=== {$label} ===\n[Dokumen PDF (hasil pindaian/gambar/tabel) dilampirkan secara visual untuk dibaca langsung oleh AI]{$note}";
                    $sources[] = $label;
                }

                continue;
            }

            // 3. Arsip ZIP -> ekstrak berkas dokumen/kode/gambar di dalamnya secara aman
            if ($ext === 'zip') {
                $zipResult = self::extractZipBundle($fullPath, $label, $attachments, $unreadable);
                if ($zipResult['text'] !== '' || $zipResult['attached'] > 0) {
                    if ($zipResult['text'] !== '') {
                        $parts[] = "=== {$label} ===\n".$zipResult['text'];
                    } else {
                        $parts[] = "=== {$label} ===\n[Berisi {$zipResult['attached']} lampiran visual dari dalam ZIP]";
                    }
                    $sources[] = $label;
                } else {
                    $unreadable[] = "{$label} [isi ZIP tidak memuat dokumen/gambar yang didukung]";
                }

                continue;
            }

            // 4. Dokumen teks & Office modern/lawas
            $extracted = self::extractTextFromFile($fullPath, $ext);
            if ($extracted !== null) {
                $parts[] = "=== {$label} ===\n".$extracted;
                $sources[] = $label;
            } else {
                $hint = in_array($ext, ['doc', 'ppt', 'xls'], true)
                    ? 'format Office lawas 97-2003 tanpa teks terbaca, gunakan DOCX/PPTX/XLSX atau PDF'
                    : 'tidak memiliki teks yang dapat dibaca otomatis';
                $unreadable[] = "{$label} [{$hint}]";
            }
        }

        return [
            'text' => implode("\n\n", $parts),
            'attachments' => $attachments,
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

    private static function extractTextFromFile(string $fullPath, string $ext): ?string
    {
        try {
            $text = match (true) {
                $ext === 'pdf' => self::extractPdf($fullPath),
                $ext === 'docx' => self::extractDocx($fullPath),
                $ext === 'pptx' => self::extractPptx($fullPath),
                $ext === 'xlsx' => self::extractXlsx($fullPath),
                $ext === 'doc' => self::extractLegacyDoc($fullPath),
                in_array($ext, self::TEXT_EXTENSIONS, true) => self::extractPlainText($fullPath),
                default => null,
            };
        } catch (Throwable $e) {
            Log::warning('DocumentTextExtractor failed', ['path' => $fullPath, 'ext' => $ext, 'error' => $e->getMessage()]);

            return null;
        }

        $text = trim((string) $text);

        return $text !== '' ? $text : null;
    }

    /**
     * @param  list<array{mime_type: string, data: string, filename: string, label: string}>  $attachments
     * @param  list<string>  $unreadable
     */
    private static function appendAttachment(
        array &$attachments,
        string $fullPath,
        string $mimeType,
        string $filename,
        string $label,
        array &$unreadable,
    ): bool {
        if (count($attachments) >= self::MAX_ATTACHMENTS) {
            $unreadable[] = "{$label} [melewati batas lampiran visual]";

            return false;
        }

        $size = @filesize($fullPath);
        if ($size === false || $size <= 0) {
            $unreadable[] = "{$label} [berkas kosong]";

            return false;
        }

        $singleLimit = str_starts_with($mimeType, 'image/')
            ? self::MAX_IMAGE_BYTES
            : self::MAX_ATTACHMENT_BYTES;

        if ($size > $singleLimit) {
            $mb = round($size / 1048576, 1);
            $limitMb = round($singleLimit / 1048576, 1);
            $unreadable[] = "{$label} [ukuran {$mb} MB melebihi batas baca AI {$limitMb} MB]";

            return false;
        }

        $usedBytes = 0;
        foreach ($attachments as $att) {
            $usedBytes += (int) ($att['raw_bytes'] ?? (int) (strlen($att['data'] ?? '') * 3 / 4));
        }
        if ($usedBytes + $size > self::MAX_TOTAL_ATTACHMENT_BYTES) {
            $unreadable[] = "{$label} [melewati total ukuran lampiran visual AI]";

            return false;
        }

        $bytes = @file_get_contents($fullPath);
        if ($bytes === false || $bytes === '') {
            $unreadable[] = "{$label} [gagal membaca berkas]";

            return false;
        }

        $attachments[] = [
            'mime_type' => $mimeType,
            'data' => base64_encode($bytes),
            'filename' => $filename,
            'label' => $label,
            'raw_bytes' => strlen($bytes),
        ];

        return true;
    }

    /**
     * Ekstrak isi arsip ZIP dengan perlindungan ukuran & jumlah entri.
     *
     * @param  list<array{mime_type: string, data: string, filename: string, label: string, raw_bytes?: int}>  $attachments
     * @param  list<string>  $unreadable
     * @return array{text: string, attached: int}
     */
    private static function extractZipBundle(string $fullPath, string $zipLabel, array &$attachments, array &$unreadable): array
    {
        $zip = new ZipArchive;
        if ($zip->open($fullPath) !== true) {
            return ['text' => '', 'attached' => 0];
        }

        $chunks = [];
        $attached = 0;
        $processed = 0;
        $maxEntryBytes = 5 * 1024 * 1024;

        try {
            for ($i = 0; $i < $zip->numFiles && $processed < 15; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'] ?? '';
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if (preg_match('#(^|/)(__MACOSX|\.git|node_modules|vendor)/|(^\.|\._)#i', $name)) {
                    continue;
                }
                if (($stat['size'] ?? 0) <= 0 || ($stat['size'] ?? 0) > $maxEntryBytes) {
                    continue;
                }

                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $base = basename($name);

                if (in_array($ext, self::TEXT_EXTENSIONS, true)) {
                    $raw = $zip->getFromIndex($i);
                    if (is_string($raw) && trim($raw) !== '') {
                        if (! mb_check_encoding($raw, 'UTF-8')) {
                            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
                        }
                        $chunks[] = "[{$base}]\n".mb_substr(trim($raw), 0, 8000);
                        $processed++;
                    }

                    continue;
                }

                if (in_array($ext, ['docx', 'pptx', 'xlsx', 'pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
                    $raw = $zip->getFromIndex($i);
                    if (! is_string($raw) || $raw === '') {
                        continue;
                    }

                    $tmp = tempnam(sys_get_temp_dir(), 'lmszip_');
                    if ($tmp === false) {
                        continue;
                    }

                    try {
                        file_put_contents($tmp, $raw);
                        if (isset(self::IMAGE_MIMES[$ext])) {
                            if (self::appendAttachment($attachments, $tmp, self::IMAGE_MIMES[$ext], $base, "{$zipLabel}: {$base}", $unreadable)) {
                                $attached++;
                                $processed++;
                            }
                        } elseif ($ext === 'pdf') {
                            $txt = self::extractTextFromFile($tmp, 'pdf');
                            $alphaLen = mb_strlen((string) preg_replace('/\s+/u', '', (string) $txt));
                            if ($txt !== null && $alphaLen >= 40) {
                                $chunks[] = "[{$base}]\n".mb_substr($txt, 0, 10000);
                                $processed++;
                            } else {
                                if (self::appendAttachment($attachments, $tmp, 'application/pdf', $base, "{$zipLabel}: {$base}", $unreadable)) {
                                    $attached++;
                                    $processed++;
                                }
                            }
                        } else {
                            $txt = self::extractTextFromFile($tmp, $ext);
                            if ($txt !== null) {
                                $chunks[] = "[{$base}]\n".mb_substr($txt, 0, 10000);
                                $processed++;
                            }
                        }
                    } finally {
                        @unlink($tmp);
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return [
            'text' => implode("\n\n", $chunks),
            'attached' => $attached,
        ];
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
            $stat = $zip->statName('word/document.xml');
            if ($stat && ($stat['size'] ?? 0) > self::MAX_OFFICE_XML_BYTES) {
                return null;
            }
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
                $stat = $zip->statName($name);
                if ($stat && ($stat['size'] ?? 0) > self::MAX_OFFICE_XML_BYTES) {
                    continue;
                }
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
            $sharedStat = $zip->statName('xl/sharedStrings.xml');
            if ((! $sharedStat || ($sharedStat['size'] ?? 0) <= self::MAX_OFFICE_XML_BYTES)
                && ($sharedXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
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
                $sheetStat = $zip->statName($name);
                if ($sheetStat && ($sheetStat['size'] ?? 0) > self::MAX_OFFICE_XML_BYTES) {
                    continue;
                }
                $xml = $zip->getFromName($name);
                $dom = $xml ? @simplexml_load_string($xml) : false;
                if (! $dom || ! isset($dom->sheetData->row)) {
                    continue;
                }
                $rows = [];
                foreach ($dom->sheetData->row as $row) {
                    if (count($rows) >= 200) {
                        break;
                    }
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

    /** Ekstraksi teks dasar untuk berkas .doc biner lawas (Word 97-2003) bila memungkinkan. */
    private static function extractLegacyDoc(string $fullPath): ?string
    {
        $raw = @file_get_contents($fullPath, false, null, 0, 500000);
        if ($raw === false || $raw === '') {
            return null;
        }

        if (preg_match_all('/[\x20-\x7E\r\n\t]{20,}/', $raw, $m)) {
            $filtered = array_filter($m[0], fn ($line) => ! preg_match('/^(Word\.Document|Microsoft|Normal\.dot|Times New Roman|Calibri|Arial|_PID_)/i', trim($line)));
            $joined = trim(implode("\n", $filtered));
            if (mb_strlen($joined) >= 60) {
                return $joined;
            }
        }

        return null;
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
