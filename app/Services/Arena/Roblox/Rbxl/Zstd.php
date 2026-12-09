<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

use App\Exceptions\ArenaException;

/**
 * Dekompresor Zstandard (RFC 8878) murni PHP untuk satu frame tanpa kamus.
 *
 * Roblox Studio versi baru menulis chunk .rbxl dengan Zstd, sehingga pembaca harus
 * memahaminya tanpa ekstensi PHP tambahan. Semua pembacaan dibatasi panjang data.
 */
final class Zstd
{
    private const MAGIC = "\x28\xB5\x2F\xFD";

    private const MAX_BLOCK = 131072;

    private const LL_BASE = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 18, 20, 22, 24, 28, 32, 40, 48, 64, 128, 256, 512, 1024, 2048, 4096, 8192, 16384, 32768, 65536];

    private const LL_BITS = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 2, 2, 3, 3, 4, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16];

    private const ML_BASE = [3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 37, 39, 41, 43, 47, 51, 59, 67, 83, 99, 131, 259, 515, 1027, 2051, 4099, 8195, 16387, 32771, 65539];

    private const ML_BITS = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 2, 2, 3, 3, 4, 4, 5, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16];

    private const LL_DEFAULT = [4, 3, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 1, 1, 1, 2, 2, 2, 2, 2, 2, 2, 2, 2, 3, 2, 1, 1, 1, 1, 1, -1, -1, -1, -1];

    private const OF_DEFAULT = [1, 1, 1, 1, 1, 1, 2, 2, 2, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, -1, -1, -1, -1, -1];

    private const ML_DEFAULT = [1, 4, 3, 2, 2, 2, 2, 2, 2, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, -1, -1, -1, -1, -1, -1, -1];

    /** @var array<string, array{sym: list<int>, nb: list<int>, base: list<int>, log: int}> */
    private static array $predefined = [];

    private int $length;

    private string $out = '';

    /** @var array{sym: list<int>, nb: list<int>, base: list<int>, bits: int}|null */
    private ?array $huffman = null;

    /** @var array<string, array{sym: list<int>, nb: list<int>, base: list<int>, log: int}> */
    private array $tables = [];

    /** @var list<int> */
    private array $repeat = [1, 4, 8];

    private int $bitBase = 0;

    private int $bitPos = 0;

    private function __construct(private readonly string $src, private readonly int $expected)
    {
        $this->length = strlen($src);
    }

    /**
     * @throws ArenaException jika data rusak, memakai kamus, atau tidak sesuai panjang yang dijanjikan
     */
    public static function decompress(string $source, int $expectedLength): string
    {
        return (new self($source, $expectedLength))->run();
    }

    public static function isFrame(string $source): bool
    {
        return str_starts_with($source, self::MAGIC);
    }

    private function run(): string
    {
        if (! self::isFrame($this->src) || $this->length < 6) {
            throw self::corrupt();
        }

        $p = 4;
        $descriptor = ord($this->src[$p++]);
        $fcsFlag = $descriptor >> 6;
        $single = ($descriptor >> 5) & 1;
        $dictBytes = [0, 1, 2, 4][$descriptor & 3];

        if ($single === 0) {
            $p++;
        }
        for ($i = 0; $i < $dictBytes; $i++) {
            if ($this->byte($p + $i) !== 0) {
                throw self::corrupt();
            }
        }
        $p += $dictBytes + [$single === 1 ? 1 : 0, 2, 4, 8][$fcsFlag];

        do {
            $header = $this->byte($p) | ($this->byte($p + 1) << 8) | ($this->byte($p + 2) << 16);
            $p += 3;
            $last = ($header & 1) === 1;
            $type = ($header >> 1) & 3;
            $size = $header >> 3;
            if ($size > self::MAX_BLOCK || $p + ($type === 1 ? 1 : $size) > $this->length) {
                throw self::corrupt();
            }

            if ($type === 0) {
                $this->out .= substr($this->src, $p, $size);
                $p += $size;
            } elseif ($type === 1) {
                $this->out .= str_repeat($this->src[$p], $size);
                $p++;
            } elseif ($type === 2) {
                $this->block($p, $p + $size);
                $p += $size;
            } else {
                throw self::corrupt();
            }

            if (strlen($this->out) > $this->expected) {
                throw self::corrupt();
            }
        } while (! $last);

        if (strlen($this->out) !== $this->expected) {
            throw self::corrupt();
        }

        return $this->out;
    }

    private function block(int $start, int $end): void
    {
        $b0 = $this->byte($start);
        $type = $b0 & 3;
        $format = ($b0 >> 2) & 3;

        if ($type <= 1) {
            if ($format === 0 || $format === 2) {
                $regen = $b0 >> 3;
                $header = 1;
            } elseif ($format === 1) {
                $regen = ($b0 | ($this->byte($start + 1) << 8)) >> 4;
                $header = 2;
            } else {
                $regen = ($b0 | ($this->byte($start + 1) << 8) | ($this->byte($start + 2) << 16)) >> 4;
                $header = 3;
            }
            if ($regen > self::MAX_BLOCK) {
                throw self::corrupt();
            }
            if ($type === 0) {
                $literals = $this->slice($start + $header, $regen, $end);
                $cursor = $start + $header + $regen;
            } else {
                $literals = str_repeat($this->src[$start + $header], $regen);
                $cursor = $start + $header + 1;
            }
        } else {
            if ($format <= 1) {
                $header = 3;
                $v = $b0 | ($this->byte($start + 1) << 8) | ($this->byte($start + 2) << 16);
                $regen = ($v >> 4) & 0x3FF;
                $compressed = ($v >> 14) & 0x3FF;
            } elseif ($format === 2) {
                $header = 4;
                $v = $b0 | ($this->byte($start + 1) << 8) | ($this->byte($start + 2) << 16) | ($this->byte($start + 3) << 24);
                $regen = ($v >> 4) & 0x3FFF;
                $compressed = ($v >> 18) & 0x3FFF;
            } else {
                $header = 5;
                $v = $b0 | ($this->byte($start + 1) << 8) | ($this->byte($start + 2) << 16) | ($this->byte($start + 3) << 24) | ($this->byte($start + 4) << 32);
                $regen = ($v >> 4) & 0x3FFFF;
                $compressed = ($v >> 22) & 0x3FFFF;
            }
            $streams = $format === 0 ? 1 : 4;
            $dataStart = $start + $header;
            $dataEnd = $dataStart + $compressed;
            if ($regen > self::MAX_BLOCK || $dataEnd > $end) {
                throw self::corrupt();
            }

            if ($type === 2) {
                $dataStart = $this->huffmanTable($dataStart, $dataEnd);
            } elseif ($this->huffman === null) {
                throw self::corrupt();
            }
            $literals = $this->huffmanLiterals($dataStart, $dataEnd, $regen, $streams);
            $cursor = $dataEnd;
        }

        $this->sequences($cursor, $end, $literals);
    }

    private function sequences(int $p, int $end, string $literals): void
    {
        $first = $this->byte($p++);
        if ($first === 0) {
            $this->out .= $literals;

            return;
        }
        if ($first < 128) {
            $count = $first;
        } elseif ($first < 255) {
            $count = (($first - 128) << 8) + $this->byte($p++);
        } else {
            $count = $this->byte($p) + ($this->byte($p + 1) << 8) + 0x7F00;
            $p += 2;
        }

        $modes = $this->byte($p++);
        $ll = $this->sequenceTable('ll', $modes >> 6, $p, $end, 9, 35, self::LL_DEFAULT, 6);
        $of = $this->sequenceTable('of', ($modes >> 4) & 3, $p, $end, 8, 31, self::OF_DEFAULT, 5);
        $ml = $this->sequenceTable('ml', ($modes >> 2) & 3, $p, $end, 9, 52, self::ML_DEFAULT, 6);

        $this->beginBackward($p, $end);
        $sLl = $this->backward($ll['log']);
        $sOf = $this->backward($of['log']);
        $sMl = $this->backward($ml['log']);

        $literalPos = 0;
        $literalLength = strlen($literals);
        for ($i = 0; $i < $count; $i++) {
            $ofCode = $of['sym'][$sOf];
            $mlCode = $ml['sym'][$sMl];
            $llCode = $ll['sym'][$sLl];
            if ($ofCode > 31 || $mlCode > 52 || $llCode > 35) {
                throw self::corrupt();
            }

            $offsetValue = (1 << $ofCode) + $this->backward($ofCode);
            $matchLength = self::ML_BASE[$mlCode] + $this->backward(self::ML_BITS[$mlCode]);
            $literalRun = self::LL_BASE[$llCode] + $this->backward(self::LL_BITS[$llCode]);

            if ($i < $count - 1) {
                $sLl = $ll['base'][$sLl] + $this->backward($ll['nb'][$sLl]);
                $sMl = $ml['base'][$sMl] + $this->backward($ml['nb'][$sMl]);
                $sOf = $of['base'][$sOf] + $this->backward($of['nb'][$sOf]);
            }
            if ($this->bitPos < 0) {
                throw self::corrupt();
            }

            if ($literalPos + $literalRun > $literalLength) {
                throw self::corrupt();
            }
            $this->out .= substr($literals, $literalPos, $literalRun);
            $literalPos += $literalRun;

            $offset = $this->resolveOffset($offsetValue, $literalRun);
            $outLength = strlen($this->out);
            if ($offset < 1 || $offset > $outLength || $outLength + $matchLength > $this->expected) {
                throw self::corrupt();
            }
            if ($offset >= $matchLength) {
                $this->out .= substr($this->out, $outLength - $offset, $matchLength);
            } else {
                $pattern = substr($this->out, $outLength - $offset);
                $this->out .= substr(str_repeat($pattern, intdiv($matchLength, $offset) + 1), 0, $matchLength);
            }
        }

        $this->out .= substr($literals, $literalPos);
    }

    private function resolveOffset(int $value, int $literalRun): int
    {
        if ($value > 3) {
            $offset = $value - 3;
            $this->repeat = [$offset, $this->repeat[0], $this->repeat[1]];

            return $offset;
        }

        $index = $value - 1 + ($literalRun === 0 ? 1 : 0);
        if ($index === 0) {
            return $this->repeat[0];
        }
        $offset = $index === 3 ? $this->repeat[0] - 1 : $this->repeat[$index];
        if ($index === 1) {
            $this->repeat = [$offset, $this->repeat[0], $this->repeat[2]];
        } else {
            $this->repeat = [$offset, $this->repeat[0], $this->repeat[1]];
        }

        return $offset;
    }

    /**
     * @param  list<int>  $defaults
     * @return array{sym: list<int>, nb: list<int>, base: list<int>, log: int}
     */
    private function sequenceTable(string $name, int $mode, int &$p, int $end, int $maxLog, int $maxSymbol, array $defaults, int $defaultLog): array
    {
        if ($mode === 0) {
            return $this->tables[$name] = self::$predefined[$name] ??= self::buildTable($defaults, $defaultLog);
        }
        if ($mode === 1) {
            $symbol = $this->byte($p++);

            return $this->tables[$name] = ['sym' => [$symbol], 'nb' => [0], 'base' => [0], 'log' => 0];
        }
        if ($mode === 2) {
            [$table, $used] = $this->readTable($p, $end, $maxLog, $maxSymbol);
            $p += $used;

            return $this->tables[$name] = $table;
        }

        return $this->tables[$name] ?? throw self::corrupt();
    }

    /**
     * @return array{0: array{sym: list<int>, nb: list<int>, base: list<int>, log: int}, 1: int}
     */
    private function readTable(int $base, int $end, int $maxLog, int $maxSymbol): array
    {
        $bit = 0;
        $log = $this->forward($base, $end, $bit, 4) + 5;
        if ($log > $maxLog) {
            throw self::corrupt();
        }

        $remaining = (1 << $log) + 1;
        $threshold = 1 << $log;
        $bits = $log + 1;
        $symbol = 0;
        $norm = [];
        $previousZero = false;

        while ($remaining > 1 && $symbol <= $maxSymbol) {
            if ($previousZero) {
                do {
                    $repeat = $this->forward($base, $end, $bit, 2);
                    for ($k = 0; $k < $repeat; $k++) {
                        $norm[$symbol++] = 0;
                    }
                } while ($repeat === 3 && $symbol <= $maxSymbol);
                if ($symbol > $maxSymbol) {
                    break;
                }
            }

            $max = (2 * $threshold - 1) - $remaining;
            $saved = $bit;
            $value = $this->forward($base, $end, $bit, $bits - 1);
            if ($value >= $max) {
                $bit = $saved;
                $value = $this->forward($base, $end, $bit, $bits);
                if ($value >= $threshold) {
                    $value -= $max;
                }
            }
            $count = $value - 1;
            $remaining -= $count < 0 ? -$count : $count;
            $norm[$symbol++] = $count;
            $previousZero = $count === 0;
            while ($remaining < $threshold) {
                $bits--;
                $threshold >>= 1;
            }
        }

        if ($remaining !== 1) {
            throw self::corrupt();
        }

        return [self::buildTable($norm, $log), ($bit + 7) >> 3];
    }

    /**
     * @param  list<int>  $norm
     * @return array{sym: list<int>, nb: list<int>, base: list<int>, log: int}
     */
    private static function buildTable(array $norm, int $log): array
    {
        $size = 1 << $log;
        $symbols = array_fill(0, $size, 0);
        $next = [];
        $high = $size - 1;
        foreach ($norm as $s => $count) {
            if ($count === -1) {
                $symbols[$high--] = $s;
                $next[$s] = 1;
            } else {
                $next[$s] = $count;
            }
        }

        $step = ($size >> 1) + ($size >> 3) + 3;
        $mask = $size - 1;
        $position = 0;
        foreach ($norm as $s => $count) {
            for ($i = 0; $i < $count; $i++) {
                $symbols[$position] = $s;
                do {
                    $position = ($position + $step) & $mask;
                } while ($position > $high);
            }
        }
        if ($position !== 0) {
            throw self::corrupt();
        }

        $nb = [];
        $base = [];
        for ($u = 0; $u < $size; $u++) {
            $s = $symbols[$u];
            $state = $next[$s]++;
            $bits = $log - self::highBit($state);
            $nb[$u] = $bits;
            $base[$u] = ($state << $bits) - $size;
        }

        return ['sym' => $symbols, 'nb' => $nb, 'base' => $base, 'log' => $log];
    }

    private function huffmanTable(int $p, int $end): int
    {
        $header = $this->byte($p++);
        $weights = [];

        if ($header >= 128) {
            $count = $header - 127;
            $bytes = intdiv($count + 1, 2);
            if ($p + $bytes > $end) {
                throw self::corrupt();
            }
            for ($i = 0; $i < $count; $i++) {
                $value = $this->byte($p + ($i >> 1));
                $weights[] = ($i & 1) === 0 ? $value >> 4 : $value & 15;
            }
            $p += $bytes;
        } else {
            $limit = $p + $header;
            if ($header === 0 || $limit > $end) {
                throw self::corrupt();
            }
            [$table, $used] = $this->readTable($p, $limit, 6, 255);
            $weights = $this->decodeWeights($table, $p + $used, $limit);
            $p = $limit;
        }

        $sum = 0;
        foreach ($weights as $weight) {
            if ($weight > 0) {
                $sum += 1 << ($weight - 1);
            }
        }
        if ($sum === 0) {
            throw self::corrupt();
        }
        $maxBits = self::highBit($sum) + 1;
        $rest = (1 << $maxBits) - $sum;
        if ($maxBits > 12 || $rest < 1 || ($rest & ($rest - 1)) !== 0) {
            throw self::corrupt();
        }
        $weights[] = self::highBit($rest) + 1;

        $size = 1 << $maxBits;
        $symbols = array_fill(0, $size, 0);
        $nb = array_fill(0, $size, 0);
        $position = 0;
        for ($weight = 1; $weight <= $maxBits; $weight++) {
            foreach ($weights as $symbol => $w) {
                if ($w !== $weight) {
                    continue;
                }
                $run = 1 << ($weight - 1);
                for ($k = 0; $k < $run; $k++) {
                    $symbols[$position] = $symbol;
                    $nb[$position++] = $maxBits - $weight + 1;
                }
            }
        }
        if ($position !== $size) {
            throw self::corrupt();
        }

        $this->huffman = ['sym' => $symbols, 'nb' => $nb, 'base' => [], 'bits' => $maxBits];

        return $p;
    }

    /**
     * @param  array{sym: list<int>, nb: list<int>, base: list<int>, log: int}  $table
     * @return list<int>
     */
    private function decodeWeights(array $table, int $start, int $end): array
    {
        $this->beginBackward($start, $end);
        $s1 = $this->backward($table['log']);
        $s2 = $this->backward($table['log']);
        $weights = [];

        while (true) {
            $weights[] = $table['sym'][$s1];
            $s1 = $table['base'][$s1] + $this->backward($table['nb'][$s1]);
            if ($this->bitPos < 0) {
                $weights[] = $table['sym'][$s2];
                break;
            }
            $weights[] = $table['sym'][$s2];
            $s2 = $table['base'][$s2] + $this->backward($table['nb'][$s2]);
            if ($this->bitPos < 0) {
                $weights[] = $table['sym'][$s1];
                break;
            }
            if (count($weights) > 255) {
                throw self::corrupt();
            }
        }

        if (count($weights) > 255) {
            throw self::corrupt();
        }

        return $weights;
    }

    private function huffmanLiterals(int $start, int $end, int $regen, int $streams): string
    {
        if ($streams === 1) {
            return $this->huffmanStream($start, $end, $regen);
        }

        if ($start + 6 > $end) {
            throw self::corrupt();
        }
        $sizes = [
            $this->byte($start) | ($this->byte($start + 1) << 8),
            $this->byte($start + 2) | ($this->byte($start + 3) << 8),
            $this->byte($start + 4) | ($this->byte($start + 5) << 8),
        ];
        $sizes[] = $end - $start - 6 - array_sum($sizes);
        $segment = intdiv($regen + 3, 4);
        $counts = [$segment, $segment, $segment, $regen - 3 * $segment];
        if ($sizes[3] < 1 || $counts[3] < 0) {
            throw self::corrupt();
        }

        $out = '';
        $cursor = $start + 6;
        foreach ($sizes as $i => $size) {
            $out .= $this->huffmanStream($cursor, $cursor + $size, $counts[$i]);
            $cursor += $size;
        }

        return $out;
    }

    private function huffmanStream(int $start, int $end, int $count): string
    {
        $huffman = $this->huffman ?? throw self::corrupt();
        $this->beginBackward($start, $end);
        $bits = $huffman['bits'];
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            $index = $this->peekBackward($bits);
            $out[] = $huffman['sym'][$index];
            $this->bitPos -= $huffman['nb'][$index];
        }
        if ($this->bitPos < 0) {
            throw self::corrupt();
        }

        return $count === 0 ? '' : pack('C*', ...$out);
    }

    private function beginBackward(int $start, int $end): void
    {
        if ($end <= $start) {
            throw self::corrupt();
        }
        $last = $this->byte($end - 1);
        if ($last === 0) {
            throw self::corrupt();
        }
        $this->bitBase = $start;
        $this->bitPos = ($end - 1 - $start) * 8 + self::highBit($last);
    }

    private function peekBackward(int $n): int
    {
        $value = 0;
        $remaining = $n;
        $cursor = $this->bitPos;
        while ($remaining > 0) {
            if ($cursor <= 0) {
                $value <<= $remaining;
                break;
            }
            $index = ($cursor - 1) >> 3;
            $available = $cursor - $index * 8;
            $take = min($remaining, $available);
            $chunk = ($this->byte($this->bitBase + $index) >> ($available - $take)) & ((1 << $take) - 1);
            $value = ($value << $take) | $chunk;
            $cursor -= $take;
            $remaining -= $take;
        }

        return $value;
    }

    private function backward(int $n): int
    {
        if ($n === 0) {
            return 0;
        }
        $value = $this->peekBackward($n);
        $this->bitPos -= $n;

        return $value;
    }

    private function forward(int $base, int $end, int &$bit, int $n): int
    {
        $value = 0;
        $got = 0;
        while ($got < $n) {
            $index = $base + ($bit >> 3);
            if ($index >= $end) {
                throw self::corrupt();
            }
            $offset = $bit & 7;
            $take = min(8 - $offset, $n - $got);
            $value |= (($this->byte($index) >> $offset) & ((1 << $take) - 1)) << $got;
            $got += $take;
            $bit += $take;
        }

        return $value;
    }

    private function byte(int $index): int
    {
        if ($index < 0 || $index >= $this->length) {
            throw self::corrupt();
        }

        return ord($this->src[$index]);
    }

    private function slice(int $start, int $count, int $end): string
    {
        if ($start + $count > $end) {
            throw self::corrupt();
        }

        return substr($this->src, $start, $count);
    }

    private static function highBit(int $value): int
    {
        $n = 0;
        while ($value > 1) {
            $value >>= 1;
            $n++;
        }

        return $n;
    }

    private static function corrupt(): ArenaException
    {
        return new ArenaException('Berkas Roblox rusak atau tidak lengkap. Simpan ulang dari Roblox Studio lalu unggah lagi.');
    }
}
