<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

/**
 * Pohon objek hasil pembacaan berkas .rbxl.
 *
 * Nilai properti memakai tipe PHP sederhana: string, bool, int, float, vektor [x, y, z],
 * warna [r, g, b] (0..1) dan CFrame {pos: [x, y, z]}. Atribut ada di kunci "attributes".
 */
final class RbxlDocument
{
    /** @var array<int, array{ref: int, class: string, name: string, parent: ?int, props: array<string, mixed>, attributes: array<string, mixed>, children: list<int>}> */
    private array $instances = [];

    /** @var list<int> */
    private array $roots = [];

    /**
     * @param  array<int, array{ref: int, class: string, name: string, parent: ?int, props: array<string, mixed>, attributes: array<string, mixed>, children: list<int>}>  $instances
     */
    public function __construct(array $instances)
    {
        $this->instances = $instances;
        foreach ($instances as $ref => $instance) {
            if ($instance['parent'] === null || ! isset($instances[$instance['parent']])) {
                $this->roots[] = $ref;
            }
        }
    }

    public function count(): int
    {
        return count($this->instances);
    }

    /**
     * @return array{ref: int, class: string, name: string, parent: ?int, props: array<string, mixed>, attributes: array<string, mixed>, children: list<int>}|null
     */
    public function get(int $ref): ?array
    {
        return $this->instances[$ref] ?? null;
    }

    /**
     * @return list<int>
     */
    public function roots(): array
    {
        return $this->roots;
    }

    /**
     * @return list<int>
     */
    public function children(int $ref): array
    {
        return $this->instances[$ref]['children'] ?? [];
    }

    public function childNamed(?int $parentRef, string $name): ?int
    {
        $candidates = $parentRef === null ? $this->roots : $this->children($parentRef);
        foreach ($candidates as $ref) {
            if ($this->instances[$ref]['name'] === $name) {
                return $ref;
            }
        }

        return null;
    }

    /**
     * Mencari objek lewat jalur nama, misalnya "Workspace/Misi01_PetiHarta".
     */
    public function find(string $path): ?int
    {
        $current = null;
        foreach (explode('/', $path) as $segment) {
            $current = $this->childNamed($current, $segment);
            if ($current === null) {
                return null;
            }
        }

        return $current;
    }

    /**
     * Semua turunan dengan urutan menurun (DFS), tidak termasuk objek itu sendiri.
     *
     * @return list<int>
     */
    public function descendants(int $ref): array
    {
        $found = [];
        $stack = array_reverse($this->children($ref));
        while ($stack !== []) {
            $current = array_pop($stack);
            $found[] = $current;
            foreach (array_reverse($this->children($current)) as $child) {
                $stack[] = $child;
            }
        }

        return $found;
    }
}
