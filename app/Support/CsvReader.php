<?php

namespace App\Support;

class CsvReader
{
    /**
     * Baca berkas CSV dengan deteksi pemisah otomatis (koma atau titik koma)
     * dan pembersihan UTF-8 BOM (umum pada ekspor Excel berbahasa Indonesia).
     *
     * @return list<list<string>>|null Null bila berkas gagal dibuka.
     */
    public static function readRows(string $path): ?array
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            return null;
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return [];
            }

            $cleanFirst = self::stripBom($firstLine);
            $delimiter = substr_count($cleanFirst, ';') > substr_count($cleanFirst, ',') ? ';' : ',';

            rewind($handle);
            $rows = [];
            $isFirst = true;

            while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($isFirst && isset($cols[0])) {
                    $cols[0] = self::stripBom((string) $cols[0]);
                    $isFirst = false;
                }

                // Lewati baris kosong sepenuhnya
                if ($cols === [null] || collect($cols)->every(fn ($c) => trim((string) $c) === '')) {
                    continue;
                }

                $rows[] = array_map(fn ($c) => trim((string) $c), $cols);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private static function stripBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF") ? substr($value, 3) : $value;
    }
}
