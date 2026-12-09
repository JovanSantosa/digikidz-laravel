<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

use App\Exceptions\ArenaException;

/**
 * Pembaca berkas biner Roblox (.rbxl) tanpa dependensi luar.
 *
 * Hanya tipe properti yang dibutuhkan penilai yang diuraikan; tipe lain dilewati karena
 * setiap chunk PROP berdiri sendiri. Chunk dikompres LZ4 (atau mentah jika panjang 0).
 */
final class RbxlReader
{
    private const MAGIC = "<roblox!\x89\xff\r\n\x1a\n\x00\x00";

    private const MAX_CHUNK = 134_217_728;

    private const MAX_INSTANCES = 300_000;

    public static function read(string $bytes): RbxlDocument
    {
        try {
            return self::parse($bytes);
        } catch (ArenaException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new ArenaException('Berkas Roblox rusak atau tidak lengkap. Simpan ulang dari Studio lalu unggah lagi.');
        }
    }

    private static function parse(string $bytes): RbxlDocument
    {
        if (str_starts_with($bytes, '<roblox ')) {
            throw new ArenaException('Berkas ini berformat XML (.rbxlx). Simpan sebagai .rbxl (File → Save to File) lalu unggah lagi.');
        }
        if (strlen($bytes) < 32 || ! str_starts_with($bytes, self::MAGIC)) {
            throw new ArenaException('Berkas bukan file Roblox (.rbxl) yang valid.');
        }

        $header = unpack('VclassCount/VinstanceCount', $bytes, 16);
        if (! is_array($header) || $header['instanceCount'] > self::MAX_INSTANCES) {
            throw new ArenaException('Berkas Roblox terlalu besar atau rusak.');
        }

        /** @var array<int, string> $classes */
        $classes = [];
        /** @var array<int, list<int>> $classRefs */
        $classRefs = [];
        /** @var array<int, array{ref: int, class: string, name: string, parent: ?int, props: array<string, mixed>, attributes: array<string, mixed>, children: list<int>}> $instances */
        $instances = [];

        $offset = 32;
        $total = strlen($bytes);
        while ($offset + 16 <= $total) {
            $name = rtrim(substr($bytes, $offset, 4), "\0");
            $head = unpack('Vcompressed/Vlength', $bytes, $offset + 4);
            $offset += 16;
            if (! is_array($head) || $head['length'] > self::MAX_CHUNK) {
                throw new ArenaException('Berkas Roblox rusak atau tidak lengkap.');
            }

            $stored = $head['compressed'] === 0 ? $head['length'] : $head['compressed'];
            if ($offset + $stored > $total) {
                throw new ArenaException('Berkas Roblox terpotong. Simpan ulang dari Roblox Studio lalu unggah lagi.');
            }
            $raw = substr($bytes, $offset, $stored);
            $offset += $stored;
            $data = $head['compressed'] === 0 ? $raw : (Zstd::isFrame($raw) ? Zstd::decompress($raw, $head['length']) : Lz4::decompress($raw, $head['length']));

            if ($name === 'END') {
                break;
            }
            if ($name === 'INST') {
                self::readInst($data, $classes, $classRefs, $instances);
            } elseif ($name === 'PROP') {
                self::readProp($data, $classes, $classRefs, $instances);
            } elseif ($name === 'PRNT') {
                self::readParents($data, $instances);
            }
        }

        return new RbxlDocument($instances);
    }

    /**
     * @param  array<int, string>  $classes
     * @param  array<int, list<int>>  $classRefs
     * @param  array<int, array<string, mixed>>  $instances
     */
    private static function readInst(string $data, array &$classes, array &$classRefs, array &$instances): void
    {
        $classId = self::int32($data, 0);
        $length = self::uint32($data, 4);
        $class = substr($data, 8, $length);
        $position = 8 + $length + 1;
        $count = self::uint32($data, $position);
        $position += 4;
        if ($count > self::MAX_INSTANCES) {
            throw new ArenaException('Berkas Roblox rusak.');
        }

        $refs = self::refs($data, $position, $count);
        $classes[$classId] = $class;
        $classRefs[$classId] = $refs;
        foreach ($refs as $ref) {
            $instances[$ref] = [
                'ref' => $ref,
                'class' => $class,
                'name' => $class,
                'parent' => null,
                'props' => [],
                'attributes' => [],
                'children' => [],
            ];
        }
    }

    /**
     * @param  array<int, string>  $classes
     * @param  array<int, list<int>>  $classRefs
     * @param  array<int, array<string, mixed>>  $instances
     */
    private static function readProp(string $data, array $classes, array $classRefs, array &$instances): void
    {
        $classId = self::int32($data, 0);
        if (! isset($classRefs[$classId])) {
            return;
        }
        $length = self::uint32($data, 4);
        $property = substr($data, 8, $length);
        $type = ord($data[8 + $length]);
        $position = 9 + $length;
        $refs = $classRefs[$classId];
        $count = count($refs);

        $values = self::values($type, $data, $position, $count);
        if ($values === null) {
            return;
        }

        foreach ($refs as $index => $ref) {
            if (! array_key_exists($index, $values)) {
                continue;
            }
            if ($property === 'Name' && $type === 1) {
                $instances[$ref]['name'] = $values[$index];
            } elseif ($property === 'AttributesSerialize' && $type === 1) {
                $instances[$ref]['attributes'] = self::attributes($values[$index]);
            } else {
                $instances[$ref]['props'][$property] = $values[$index];
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $instances
     */
    private static function readParents(string $data, array &$instances): void
    {
        $count = self::uint32($data, 1);
        $position = 5;
        $children = self::refs($data, $position, $count);
        $parents = self::refs($data, $position, $count);

        foreach ($children as $index => $child) {
            if (! isset($instances[$child])) {
                continue;
            }
            $parent = $parents[$index];
            if ($parent >= 0 && isset($instances[$parent])) {
                $instances[$child]['parent'] = $parent;
                $instances[$parent]['children'][] = $child;
            }
        }
    }

    /**
     * @return list<mixed>|null
     */
    private static function values(int $type, string $data, int $position, int $count): ?array
    {
        switch ($type) {
            case 0x01:
                $out = [];
                for ($i = 0; $i < $count; $i++) {
                    $length = self::uint32($data, $position);
                    $out[] = substr($data, $position + 4, $length);
                    $position += 4 + $length;
                }

                return $out;
            case 0x02:
                $out = [];
                for ($i = 0; $i < $count; $i++) {
                    $out[] = ord($data[$position + $i]) !== 0;
                }

                return $out;
            case 0x03:
                return array_map(self::unzigzag(...), self::planes($data, $position, $count));
            case 0x04:
                return self::floats($data, $position, $count);
            case 0x05:
                $out = [];
                for ($i = 0; $i < $count; $i++) {
                    $out[] = unpack('e', $data, $position + $i * 8)[1];
                }

                return $out;
            case 0x0B:
            case 0x12:
                return self::planes($data, $position, $count);
            case 0x0C:
                $r = self::floats($data, $position, $count);
                $g = self::floats($data, $position + 4 * $count, $count);
                $b = self::floats($data, $position + 8 * $count, $count);

                return self::zip3($r, $g, $b);
            case 0x0E:
                $x = self::floats($data, $position, $count);
                $y = self::floats($data, $position + 4 * $count, $count);
                $z = self::floats($data, $position + 8 * $count, $count);

                return self::zip3($x, $y, $z);
            case 0x10:
                return self::cframes($data, $position, $count);
            case 0x13:
                return self::refs($data, $position, $count);
            case 0x1A:
                $r = array_values(unpack('C*', substr($data, $position, $count)) ?: []);
                $g = array_values(unpack('C*', substr($data, $position + $count, $count)) ?: []);
                $b = array_values(unpack('C*', substr($data, $position + 2 * $count, $count)) ?: []);

                return self::zip3(
                    array_map(static fn (int $v): float => $v / 255, $r),
                    array_map(static fn (int $v): float => $v / 255, $g),
                    array_map(static fn (int $v): float => $v / 255, $b),
                );
            default:
                return null;
        }
    }

    /**
     * @return list<array{pos: array{0: float, 1: float, 2: float}}>
     */
    private static function cframes(string $data, int $position, int $count): array
    {
        for ($i = 0; $i < $count; $i++) {
            $rotation = ord($data[$position++]);
            if ($rotation === 0) {
                $position += 36;
            }
        }
        $x = self::floats($data, $position, $count);
        $y = self::floats($data, $position + 4 * $count, $count);
        $z = self::floats($data, $position + 8 * $count, $count);

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = ['pos' => [$x[$i], $y[$i], $z[$i]]];
        }

        return $out;
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @param  list<float>  $c
     * @return list<array{0: float, 1: float, 2: float}>
     */
    private static function zip3(array $a, array $b, array $c): array
    {
        $out = [];
        foreach ($a as $i => $value) {
            $out[] = [$value, $b[$i], $c[$i]];
        }

        return $out;
    }

    /**
     * Membaca $count nilai 32-bit yang disusun per byte (big-endian, satu bidang per byte).
     *
     * @return list<int>
     */
    private static function planes(string $data, int $position, int $count): array
    {
        if ($count === 0) {
            return [];
        }
        $b0 = array_values(unpack('C*', substr($data, $position, $count)) ?: []);
        $b1 = array_values(unpack('C*', substr($data, $position + $count, $count)) ?: []);
        $b2 = array_values(unpack('C*', substr($data, $position + 2 * $count, $count)) ?: []);
        $b3 = array_values(unpack('C*', substr($data, $position + 3 * $count, $count)) ?: []);

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = ($b0[$i] << 24) | ($b1[$i] << 16) | ($b2[$i] << 8) | $b3[$i];
        }

        return $out;
    }

    /**
     * @return list<float>
     */
    private static function floats(string $data, int $position, int $count): array
    {
        $out = [];
        foreach (self::planes($data, $position, $count) as $bits) {
            $rotated = (($bits >> 1) | (($bits & 1) << 31)) & 0xFFFFFFFF;
            $out[] = unpack('G', pack('N', $rotated))[1];
        }

        return $out;
    }

    /**
     * Referent: zigzag lalu selisih berurutan.
     *
     * @return list<int>
     */
    private static function refs(string $data, int &$position, int $count): array
    {
        $out = [];
        $current = 0;
        foreach (self::planes($data, $position, $count) as $value) {
            $current += self::unzigzag($value);
            $out[] = $current;
        }
        $position += 4 * $count;

        return $out;
    }

    private static function unzigzag(int $value): int
    {
        return ($value >> 1) ^ -($value & 1);
    }

    private static function int32(string $data, int $position): int
    {
        $value = unpack('V', $data, $position)[1];

        return $value >= 0x80000000 ? $value - 0x100000000 : $value;
    }

    private static function uint32(string $data, int $position): int
    {
        return unpack('V', $data, $position)[1];
    }

    /**
     * @return array<string, mixed>
     */
    private static function attributes(string $blob): array
    {
        if (strlen($blob) < 4) {
            return [];
        }
        $count = unpack('V', $blob)[1];
        $position = 4;
        $length = strlen($blob);
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            if ($position + 4 > $length) {
                break;
            }
            $keyLength = unpack('V', $blob, $position)[1];
            $key = substr($blob, $position + 4, $keyLength);
            $position += 4 + $keyLength;
            if ($position >= $length) {
                break;
            }
            $type = ord($blob[$position++]);

            switch ($type) {
                case 0x02:
                    $size = unpack('V', $blob, $position)[1];
                    $out[$key] = substr($blob, $position + 4, $size);
                    $position += 4 + $size;
                    break;
                case 0x03:
                    $out[$key] = ord($blob[$position++]) !== 0;
                    break;
                case 0x04:
                    $out[$key] = self::int32($blob, $position);
                    $position += 4;
                    break;
                case 0x05:
                    if ($position + 4 > $length) {
                        return $out;
                    }
                    $out[$key] = unpack('g', $blob, $position)[1];
                    $position += 4;
                    break;
                case 0x06:
                    if ($position + 8 > $length) {
                        return $out;
                    }
                    $out[$key] = unpack('e', $blob, $position)[1];
                    $position += 8;
                    break;
                default:
                    return $out;
            }
        }

        return $out;
    }
}
