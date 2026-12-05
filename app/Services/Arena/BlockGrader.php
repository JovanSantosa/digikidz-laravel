<?php

declare(strict_types=1);

namespace App\Services\Arena;

final class BlockGrader
{
    /** @var list<array<string, mixed>> */
    private const FIXES = [
        ['i' => 0, 'n' => 10],
        ['i' => 0, 'mode' => 'change'],
        ['i' => 0, 'value' => 'y'],
        ['i' => 1, 'value' => 'y'],
        ['i' => 1, 'n' => 3],
        ['i' => 2, 'n' => 2],
        ['i' => 0, 'op' => '>'],
        ['i' => 0, 'op' => '<'],
        ['i' => 2, 'n' => 1],
        ['i' => 0, 'n' => 9],
    ];

    /** @var list<int> */
    public const TEST_OFFSETS = [-8, 0, 1, 4, 5, 9, 10, 13];

    public function __construct(
        private readonly MissionCatalog $catalog,
    ) {}

    /**
     * @return array{event: string, blocks: list<array<string, mixed>>}
     */
    public function solution(int $id): array
    {
        $mission = $this->catalog->find($id);
        $ref = $this->catalog->fresh($mission);
        $patch = self::FIXES[$id];
        $index = $patch['i'];
        unset($patch['i']);
        $ref['blocks'][$index] = array_merge($ref['blocks'][$index], $patch);

        return $ref;
    }

    public function pass(int $id, mixed $program): bool
    {
        $mission = $this->catalog->find($id);
        if ($mission === null || ! $this->catalog->valid($mission, $program)) {
            return false;
        }

        $ref = $this->solution($id);
        $trace = in_array($id, [4, 5, 8], true);

        foreach (self::TEST_OFFSETS as $offset) {
            $a = array_merge(MissionCatalog::INITIAL, [
                'x' => $offset,
                'y' => -$offset,
                'skor' => $offset,
                'energi' => $offset,
                'ukuran' => 97,
            ]);
            $b = $a;

            foreach (['kanan', 'atas', 'spasi', 'bendera', $mission['event'], $mission['event']] as $ev) {
                $r = $this->catalog->simulate($ref, $a, $ev);
                $s = $this->catalog->simulate($program, $b, $ev);
                if ($s['truncated']) {
                    return false;
                }
                if ($r['state'] !== $s['state']) {
                    return false;
                }
                if ($trace && $r['history'] !== $s['history']) {
                    return false;
                }
                $a = $r['state'];
                $b = $s['state'];
            }
        }

        return true;
    }
}
