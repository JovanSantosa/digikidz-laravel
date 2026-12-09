<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

/**
 * Penulis berkas biner Roblox (.rbxl) dari pohon objek deklaratif.
 *
 * Simpul: ['class' => string, 'name' => string, 'props' => array, 'attributes' => array, 'children' => list].
 * Tipe tiap properti ditentukan oleh {@see RbxlProps}; properti yang tidak diisi memakai
 * nilai bawaan Roblox. Chunk memakai blok LZ4 literal-saja, yang sah tanpa algoritma kompresi.
 */
final class RbxlWriter
{
    private const MAGIC = "<roblox!\x89\xff\r\n\x1a\n\x00\x00";

    /** @var list<array<string, mixed>> */
    private array $flat = [];

    /**
     * @param  list<array<string, mixed>>  $roots
     */
    public function write(array $roots): string
    {
        $this->flat = [];
        foreach ($roots as $root) {
            $this->flatten($root, -1);
        }

        /** @var array<string, list<int>> $byClass */
        $byClass = [];
        foreach ($this->flat as $ref => $node) {
            $byClass[$node['class']][] = $ref;
        }
        $classIds = array_flip(array_keys($byClass));

        $body = '';
        foreach ($byClass as $class => $refs) {
            $body .= $this->chunk('INST', $this->instChunk($classIds[$class], $class, $refs));
        }
        foreach ($byClass as $class => $refs) {
            foreach ($this->propertyChunks($classIds[$class], $class, $refs) as $data) {
                $body .= $this->chunk('PROP', $data);
            }
        }
        $body .= $this->chunk('PRNT', $this->parentChunk());
        $body .= "END\0\0\0\0\0\0\0\0\0\x09\0\0\0\0\0\0\0</roblox>";

        return self::MAGIC.pack('VV', count($byClass), count($this->flat))."\0\0\0\0\0\0\0\0".$body;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function flatten(array $node, int $parent): void
    {
        $ref = count($this->flat);
        $this->flat[$ref] = [
            'class' => (string) $node['class'],
            'name' => (string) ($node['name'] ?? $node['class']),
            'props' => (array) ($node['props'] ?? []),
            'attributes' => (array) ($node['attributes'] ?? []),
            'parent' => $parent,
        ];
        foreach ((array) ($node['children'] ?? []) as $child) {
            $this->flatten($child, $ref);
        }
    }

    private function chunk(string $name, string $data): string
    {
        $block = Lz4::literalBlock($data);

        return str_pad($name, 4, "\0").pack('VVV', strlen($block), strlen($data), 0).$block;
    }

    /**
     * @param  list<int>  $refs
     */
    private function instChunk(int $classId, string $class, array $refs): string
    {
        $service = RbxlProps::isService($class);
        $data = pack('V', $classId).$this->string($class).($service ? "\x01" : "\x00").pack('V', count($refs));
        $data .= $this->interleave(array_map($this->zigzag(...), $this->deltas($refs)));
        if ($service) {
            $data .= str_repeat("\x01", count($refs));
        }

        return $data;
    }

    /**
     * @param  list<int>  $refs
     * @return list<string>
     */
    private function propertyChunks(int $classId, string $class, array $refs): array
    {
        $names = ['Name' => true];
        foreach ($refs as $ref) {
            foreach (array_keys($this->flat[$ref]['props']) as $property) {
                $names[$property] = true;
            }
        }

        $chunks = [];
        foreach (array_keys($names) as $property) {
            $type = $property === 'Name' ? RbxlProps::STRING : RbxlProps::typeOf($class, $property);
            $name = $property === 'Name' ? 'Name' : RbxlProps::serializedName($class, $property);
            $values = [];
            foreach ($refs as $ref) {
                $node = $this->flat[$ref];
                if ($property === 'Name') {
                    $values[] = $node['name'];
                } elseif (array_key_exists($property, $node['props'])) {
                    $values[] = $node['props'][$property];
                } else {
                    $values[] = RbxlProps::defaultOf($class, $property, $type);
                }
            }
            $chunks[] = pack('V', $classId).$this->string($name).chr($type).$this->encode($type, $values);
        }

        $hasAttributes = false;
        foreach ($refs as $ref) {
            $hasAttributes = $hasAttributes || $this->flat[$ref]['attributes'] !== [];
        }
        if ($hasAttributes) {
            $blobs = array_map(fn (int $ref): string => $this->attributes($this->flat[$ref]['attributes']), $refs);
            $chunks[] = pack('V', $classId).$this->string('AttributesSerialize').chr(RbxlProps::STRING).$this->encode(RbxlProps::STRING, $blobs);
        }

        return $chunks;
    }

    private function parentChunk(): string
    {
        $children = [];
        $parents = [];
        foreach ($this->flat as $ref => $node) {
            $children[] = $ref;
            $parents[] = $node['parent'];
        }

        return "\x00".pack('V', count($children))
            .$this->interleave(array_map($this->zigzag(...), $this->deltas($children)))
            .$this->interleave(array_map($this->zigzag(...), $this->deltas($parents)));
    }

    /**
     * @param  list<mixed>  $values
     */
    private function encode(int $type, array $values): string
    {
        switch ($type) {
            case RbxlProps::STRING:
                return implode('', array_map(fn (mixed $v): string => $this->string((string) $v), $values));
            case RbxlProps::BOOL:
                return implode('', array_map(static fn (mixed $v): string => $v ? "\x01" : "\x00", $values));
            case RbxlProps::INT32:
                return $this->interleave(array_map(fn (mixed $v): int => $this->zigzag((int) $v), $values));
            case RbxlProps::FLOAT:
                return $this->floats(array_map(static fn (mixed $v): float => (float) $v, $values));
            case RbxlProps::DOUBLE:
                return implode('', array_map(static fn (mixed $v): string => pack('e', (float) $v), $values));
            case RbxlProps::UDIM2:
                return $this->floats(array_map(static fn (array $v): float => (float) $v[0], $values))
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[2], $values))
                    .$this->interleave(array_map(fn (array $v): int => $this->zigzag((int) $v[1]), $values))
                    .$this->interleave(array_map(fn (array $v): int => $this->zigzag((int) $v[3]), $values));
            case RbxlProps::BRICKCOLOR:
            case RbxlProps::ENUM:
                return $this->interleave(array_map(static fn (mixed $v): int => (int) $v, $values));
            case RbxlProps::COLOR3:
            case RbxlProps::VECTOR3:
                return $this->floats(array_map(static fn (array $v): float => (float) $v[0], $values))
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[1], $values))
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[2], $values));
            case RbxlProps::CFRAME:
                $data = str_repeat("\x02", count($values));

                return $data
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[0], $values))
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[1], $values))
                    .$this->floats(array_map(static fn (array $v): float => (float) $v[2], $values));
            case RbxlProps::COLOR3UINT8:
                $channel = static fn (int $i): string => implode('', array_map(
                    static fn (array $v): string => chr(max(0, min(255, (int) round($v[$i] * 255)))),
                    $values,
                ));

                return $channel(0).$channel(1).$channel(2);
        }

        throw new \LogicException('Tipe properti tidak didukung: '.$type);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function attributes(array $attributes): string
    {
        if ($attributes === []) {
            return '';
        }
        $blob = pack('V', count($attributes));
        foreach ($attributes as $key => $value) {
            $blob .= $this->string((string) $key);
            if (is_bool($value)) {
                $blob .= "\x03".($value ? "\x01" : "\x00");
            } elseif (is_string($value)) {
                $blob .= "\x02".$this->string($value);
            } else {
                $blob .= "\x05".pack('g', (float) $value);
            }
        }

        return $blob;
    }

    private function string(string $value): string
    {
        return pack('V', strlen($value)).$value;
    }

    /**
     * @param  list<int>  $values
     * @return list<int>
     */
    private function deltas(array $values): array
    {
        $out = [];
        $previous = 0;
        foreach ($values as $value) {
            $out[] = $value - $previous;
            $previous = $value;
        }

        return $out;
    }

    private function zigzag(int $value): int
    {
        return (($value << 1) ^ ($value >> 63)) & 0xFFFFFFFF;
    }

    /**
     * @param  list<float>  $values
     */
    private function floats(array $values): string
    {
        $words = [];
        foreach ($values as $value) {
            $bits = unpack('N', pack('G', $value))[1];
            $words[] = (($bits << 1) | ($bits >> 31)) & 0xFFFFFFFF;
        }

        return $this->interleave($words);
    }

    /**
     * @param  list<int>  $words
     */
    private function interleave(array $words): string
    {
        $planes = ['', '', '', ''];
        foreach ($words as $word) {
            $planes[0] .= chr(($word >> 24) & 0xFF);
            $planes[1] .= chr(($word >> 16) & 0xFF);
            $planes[2] .= chr(($word >> 8) & 0xFF);
            $planes[3] .= chr($word & 0xFF);
        }

        return implode('', $planes);
    }
}
