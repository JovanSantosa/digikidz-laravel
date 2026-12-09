<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use ZipArchive;

/**
 * Membaca dan menulis berkas proyek tunggal Construct 3 (.c3p), yaitu arsip ZIP berisi
 * project.c3proj dan satu berkas JSON untuk setiap event sheet.
 */
final class ConstructProject
{
    public const MAX_PROJECT_BYTES = 12 * 1024 * 1024;

    private const MAX_FILES = 1200;

    private const MAX_TOTAL_BYTES = 48 * 1024 * 1024;

    private const MAX_JSON_BYTES = 2 * 1024 * 1024;

    private const MAX_SHEETS = 50;

    private const LAYOUT = 'Layout 1';

    /**
     * Membuat proyek awal berisi satu layout, satu event sheet, dan objek Keyboard.
     *
     * @param  array<string, mixed>  $sheet
     */
    public function build(array $sheet, string $title): string
    {
        $sheetName = (string) $sheet['name'];

        $files = [
            'project.c3proj' => [
                'projectFormatVersion' => 1,
                'savedWithRelease' => 42000,
                'name' => $title,
                'description' => '',
                'version' => '1.0.0.0',
                'author' => 'DIGIKIDZ',
                'website' => '',
                'usedAddons' => [
                    ['type' => 'plugin', 'id' => 'Keyboard', 'name' => 'Keyboard', 'author' => 'Scirra', 'version' => '1.0.0.0'],
                ],
                'objectTypes' => ['items' => ['Keyboard'], 'subfolders' => []],
                'families' => ['items' => [], 'subfolders' => []],
                'layouts' => ['items' => [self::LAYOUT], 'subfolders' => []],
                'eventSheets' => ['items' => [$sheetName], 'subfolders' => []],
                'timelines' => ['items' => [], 'subfolders' => []],
                'scripts' => ['items' => [], 'subfolders' => []],
                'containers' => [],
                'firstLayout' => self::LAYOUT,
                'viewportWidth' => 1280,
                'viewportHeight' => 720,
                'runtime' => 'c3',
            ],
            'objectTypes/Keyboard.json' => [
                'name' => 'Keyboard',
                'plugin-id' => 'Keyboard',
                'sid' => 200000000000001,
                'singleglobal-inst' => ['type' => 'Keyboard', 'properties' => [], 'tags' => ''],
            ],
            'layouts/'.self::LAYOUT.'.json' => [
                'name' => self::LAYOUT,
                'sid' => 200000000000002,
                'eventSheet' => $sheetName,
                'layers' => [[
                    'name' => 'Layer 0',
                    'sid' => 200000000000003,
                    'instances' => [],
                    'effectTypes' => [],
                ]],
                'nonworld-instances' => [],
            ],
            'eventSheets/'.$sheetName.'.json' => $sheet,
        ];

        return $this->zip(array_map(
            static fn (array $data): string => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $files,
        ));
    }

    /**
     * Mengembalikan semua event sheet di dalam proyek, diurutkan menurut nama berkas.
     *
     * @return list<array<string, mixed>>
     */
    public function readEventSheets(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_PROJECT_BYTES) {
            throw new ArenaException('Ukuran proyek melebihi 12 MB.', 413);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'c3p_');
        if ($tmpPath === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat diproses.');
        }

        try {
            file_put_contents($tmpPath, $bytes);
            $zip = new ZipArchive;
            if ($zip->open($tmpPath) !== true) {
                throw new ArenaException('Berkas .c3p tidak valid. Pastikan kamu menyimpannya sebagai proyek tunggal (.c3p).');
            }

            try {
                $raw = $this->readEntries($zip);
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($tmpPath);
        }

        ksort($raw);
        $sheets = [];
        foreach ($raw as $json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded) && isset($decoded['events']) && is_array($decoded['events'])) {
                $sheets[] = $decoded;
            }
        }

        return $sheets;
    }

    /**
     * @return array<string, string>
     */
    private function readEntries(ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        if ($count > self::MAX_FILES) {
            throw new ArenaException('Proyek terlalu besar.');
        }

        $total = 0;
        $hasIndex = false;
        $sheetIndexes = [];
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $size = (int) ($stat['size'] ?? 0);
            $total += $size;
            if ($total > self::MAX_TOTAL_BYTES) {
                throw new ArenaException('Proyek terlalu besar.');
            }

            $name = (string) ($stat['name'] ?? '');
            if ($name === 'project.c3proj') {
                $hasIndex = true;
            } elseif (preg_match('#^eventSheets/.+\.json$#i', $name) === 1) {
                if ($size > self::MAX_JSON_BYTES) {
                    throw new ArenaException('Event sheet terlalu besar.');
                }
                $sheetIndexes[$name] = $i;
            }
        }

        if (! $hasIndex) {
            throw new ArenaException('Berkas proyek Construct tidak lengkap. Unggah berkas .c3p dari Construct.');
        }
        if (count($sheetIndexes) > self::MAX_SHEETS) {
            throw new ArenaException('Jumlah event sheet terlalu banyak.');
        }

        $raw = [];
        foreach ($sheetIndexes as $name => $index) {
            $content = $zip->getFromIndex($index, self::MAX_JSON_BYTES + 1);
            if ($content === false || strlen($content) > self::MAX_JSON_BYTES) {
                throw new ArenaException('Event sheet terlalu besar.');
            }
            $raw[$name] = $content;
        }

        return $raw;
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'c3p_');
        if ($tmpPath === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
            }
            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();

            $bytes = file_get_contents($tmpPath);
        } finally {
            @unlink($tmpPath);
        }

        if ($bytes === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
        }

        return $bytes;
    }
}
