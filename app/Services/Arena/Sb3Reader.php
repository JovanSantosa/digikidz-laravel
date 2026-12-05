<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Exceptions\ArenaException;
use ZipArchive;

final class Sb3Reader
{
    public const MAX_PROJECT_BYTES = 12 * 1024 * 1024;

    private const MAX_FILES = 1200;

    private const MAX_TOTAL_BYTES = 48 * 1024 * 1024;

    private const MAX_JSON_BYTES = 1024 * 1024;

    /**
     * @return array<string, mixed>
     */
    public function read(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_PROJECT_BYTES) {
            throw new ArenaException('Ukuran proyek melebihi 12 MB.', 413);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'sb3_');
        if ($tmpPath === false) {
            throw new ArenaException('Berkas proyek Scratch tidak dapat diproses.');
        }

        try {
            file_put_contents($tmpPath, $bytes);
            $zip = new ZipArchive;
            if ($zip->open($tmpPath) !== true) {
                throw new ArenaException('Berkas .sb3 tidak valid.');
            }

            try {
                $count = $zip->numFiles;
                if ($count > self::MAX_FILES) {
                    throw new ArenaException('Proyek terlalu besar.');
                }

                $total = 0;
                $projectIndex = null;
                for ($i = 0; $i < $count; $i++) {
                    $stat = $zip->statIndex($i);
                    if ($stat === false) {
                        continue;
                    }
                    $size = (int) ($stat['size'] ?? 0);
                    if ($size < 0) {
                        throw new ArenaException('Berkas .sb3 tidak valid.');
                    }
                    $total += $size;
                    if ($total > self::MAX_TOTAL_BYTES) {
                        throw new ArenaException('Proyek terlalu besar.');
                    }
                    if (($stat['name'] ?? '') === 'project.json') {
                        if ($size > self::MAX_JSON_BYTES) {
                            throw new ArenaException('Jumlah skrip terlalu besar.');
                        }
                        $projectIndex = $i;
                    }
                }

                if ($projectIndex === null) {
                    throw new ArenaException('Berkas proyek Scratch tidak lengkap.');
                }

                $rawJson = $zip->getFromIndex($projectIndex, self::MAX_JSON_BYTES + 1);
                if ($rawJson === false || strlen($rawJson) > self::MAX_JSON_BYTES) {
                    throw new ArenaException('Berkas proyek Scratch tidak lengkap.');
                }
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($tmpPath);
        }

        $json = json_decode($rawJson, true);
        if (! is_array($json)
            || ! isset($json['targets'])
            || ! is_array($json['targets'])
            || count($json['targets']) > 100) {
            throw new ArenaException('Data proyek Scratch tidak valid.');
        }

        $hasStage = false;
        foreach ($json['targets'] as $target) {
            if (! is_array($target) || ! isset($target['blocks']) || ! is_array($target['blocks'])) {
                throw new ArenaException('Data proyek Scratch tidak valid.');
            }
            if (! empty($target['isStage'])) {
                $hasStage = true;
            }
        }

        if (! $hasStage) {
            throw new ArenaException('Data proyek Scratch tidak valid.');
        }

        return $json;
    }
}
