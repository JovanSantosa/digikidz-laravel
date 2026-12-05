<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Exceptions\ArenaException;

final class RosterParser
{
    /**
     * @return list<array{name: string, code: string}>
     */
    public function parse(string $text): array
    {
        $participants = [];
        $seen = [];
        $lines = preg_split('/\r?\n/', $text) ?: [];

        foreach ($lines as $index => $raw) {
            if (trim($raw) === '') {
                continue;
            }
            $separator = str_contains($raw, "\t") ? "\t" : (str_contains($raw, ';') ? ';' : ',');
            $parts = array_map(static fn (string $value): string => trim($value), explode($separator, $raw));
            $name = $parts[0] ?? '';
            $rawCode = $parts[1] ?? '';

            if ($participants === []
                && preg_match('/^(nama|nama peserta)$/i', $name) === 1
                && preg_match('/^(kode|kode peserta)$/i', $rawCode) === 1) {
                continue;
            }

            $lineNumber = $index + 1;
            if (count($parts) !== 2 || $name === '' || $rawCode === '') {
                throw new ArenaException("Baris {$lineNumber} harus berisi dua kolom: nama dan kode.");
            }
            if (mb_strlen($name) > 60) {
                throw new ArenaException("Nama pada baris {$lineNumber} terlalu panjang (maksimal 60 karakter).");
            }

            $code = strtoupper($rawCode);
            if (preg_match('/^[A-Z0-9_-]{1,48}$/', $code) !== 1) {
                throw new ArenaException("Periksa kode pada baris {$lineNumber}. Gunakan 1–48 huruf, angka, tanda hubung, atau garis bawah.");
            }
            if (isset($seen[$code])) {
                throw new ArenaException("Kode {$code} muncul di baris {$seen[$code]} dan {$lineNumber}.");
            }

            $participants[] = ['name' => $name, 'code' => $code];
            $seen[$code] = $lineNumber;
        }

        if ($participants === []) {
            throw new ArenaException('Isi minimal satu pasangan nama dan kode peserta.');
        }

        return $participants;
    }
}
