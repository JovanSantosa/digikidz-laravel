<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

use App\Exceptions\ArenaException;

/**
 * Kompresi blok LZ4 murni PHP, dipakai oleh format biner Roblox (.rbxl).
 */
final class Lz4
{
    /**
     * Mengembalikan data asli dari satu blok LZ4 dengan panjang hasil yang sudah diketahui.
     *
     * @throws ArenaException jika blok rusak atau tidak sesuai panjang yang dijanjikan
     */
    public static function decompress(string $source, int $expectedLength): string
    {
        $out = '';
        $length = strlen($source);
        $position = 0;

        while ($position < $length) {
            $token = ord($source[$position++]);

            $literal = $token >> 4;
            if ($literal === 15) {
                do {
                    if ($position >= $length) {
                        throw self::corrupt();
                    }
                    $extra = ord($source[$position++]);
                    $literal += $extra;
                } while ($extra === 255);
            }

            if ($position + $literal > $length || strlen($out) + $literal > $expectedLength) {
                throw self::corrupt();
            }
            $out .= substr($source, $position, $literal);
            $position += $literal;

            if ($position >= $length) {
                break;
            }
            if ($position + 2 > $length) {
                throw self::corrupt();
            }

            $offset = ord($source[$position]) | (ord($source[$position + 1]) << 8);
            $position += 2;

            $match = $token & 15;
            if ($match === 15) {
                do {
                    if ($position >= $length) {
                        throw self::corrupt();
                    }
                    $extra = ord($source[$position++]);
                    $match += $extra;
                } while ($extra === 255);
            }
            $match += 4;

            $outLength = strlen($out);
            if ($offset === 0 || $offset > $outLength || $outLength + $match > $expectedLength) {
                throw self::corrupt();
            }

            if ($offset >= $match) {
                $out .= substr($out, $outLength - $offset, $match);
            } else {
                $pattern = substr($out, $outLength - $offset);
                $out .= substr(str_repeat($pattern, intdiv($match, $offset) + 1), 0, $match);
            }
        }

        if (strlen($out) !== $expectedLength) {
            throw self::corrupt();
        }

        return $out;
    }

    /**
     * Membungkus data menjadi blok LZ4 yang sah tanpa kompresi (hanya literal).
     */
    public static function literalBlock(string $data): string
    {
        $length = strlen($data);
        if ($length < 15) {
            return chr($length << 4).$data;
        }

        $block = chr(0xF0);
        $remaining = $length - 15;
        while ($remaining >= 255) {
            $block .= chr(255);
            $remaining -= 255;
        }

        return $block.chr($remaining).$data;
    }

    private static function corrupt(): ArenaException
    {
        return new ArenaException('Berkas Roblox rusak atau tidak lengkap. Simpan ulang dari Roblox Studio lalu unggah lagi.');
    }
}
