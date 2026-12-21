<?php

declare(strict_types=1);

namespace App\Services\Arena;

/**
 * Jenis sesi peserta: lomba resmi, atau latihan (soal sederhana, papan skor terpisah, boleh dikerjakan di rumah).
 */
enum ArenaMode: string
{
    case Competition = 'lomba';
    case Practice = 'latihan';

    public static function fromEntry(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Competition;
    }
}
