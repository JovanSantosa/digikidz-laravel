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
        ['i' => 1, 'mode' => 'set'],
        ['i' => 0, 'n' => 3],
        ['i' => 0, 'op' => '>'],
        ['i' => 1, 'mode' => 'set'],
        ['i' => 0, 'n' => 2],
        ['i' => 2, 'mode' => 'set'],
    ];

    /** @var list<int> */
    public const TEST_OFFSETS = [-8, 0, 1, 4, 5, 9, 10, 13];

    /** @var array<int, array{event: string, blocks: list<array<string, mixed>>}> */
    private array $solutions = [];

    /** @var array<int, list<list<array{state: array<string, int|float>, history: list<array<string, int|float>>}>>> */
    private array $expectedRuns = [];

    /**
     * @param  list<array<string, mixed>>  $fixes  perbaikan satu blok per misi (kunci jawaban)
     */
    public function __construct(
        private readonly MissionCatalog $catalog,
        private readonly array $fixes = self::FIXES,
    ) {}

    /**
     * @return array{event: string, blocks: list<array<string, mixed>>}
     */
    public function solution(int $id): array
    {
        if (isset($this->solutions[$id])) {
            return $this->solutions[$id];
        }

        $mission = $this->catalog->find($id);
        $ref = $this->catalog->fresh($mission);
        $patch = $this->fixes[$id];
        $index = $patch['i'];
        unset($patch['i']);
        $ref['blocks'][$index] = array_merge($ref['blocks'][$index], $patch);

        return $this->solutions[$id] = $ref;
    }

    public function pass(int $id, mixed $program): bool
    {
        $mission = $this->catalog->find($id);
        if ($mission === null || ! $this->catalog->valid($mission, $program)) {
            return false;
        }

        $trace = $this->catalog->usesTrace($id);
        $expectedRuns = $this->expectedRuns($id, $mission['event']);

        foreach (self::TEST_OFFSETS as $offsetIdx => $offset) {
            $b = array_merge(MissionCatalog::INITIAL, [
                'x' => $offset,
                'y' => -$offset,
                'skor' => $offset,
                'energi' => $offset,
                'ukuran' => 97,
                'waktu' => $offset,
                'level' => $offset,
                'kostum' => $offset,
                'latar' => $offset,
            ]);

            foreach (['kanan', 'atas', 'spasi', 'bendera', $mission['event'], $mission['event']] as $evIdx => $ev) {
                $r = $expectedRuns[$offsetIdx][$evIdx];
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
                $b = $s['state'];
            }
        }

        return true;
    }

    /**
     * @return list<list<array{state: array<string, int|float>, history: list<array<string, int|float>>}>>
     */
    private function expectedRuns(int $id, string $missionEvent): array
    {
        if (isset($this->expectedRuns[$id])) {
            return $this->expectedRuns[$id];
        }

        $ref = $this->solution($id);
        $runs = [];

        foreach (self::TEST_OFFSETS as $offset) {
            $a = array_merge(MissionCatalog::INITIAL, [
                'x' => $offset,
                'y' => -$offset,
                'skor' => $offset,
                'energi' => $offset,
                'ukuran' => 97,
                'waktu' => $offset,
                'level' => $offset,
                'kostum' => $offset,
                'latar' => $offset,
            ]);
            $row = [];
            foreach (['kanan', 'atas', 'spasi', 'bendera', $missionEvent, $missionEvent] as $ev) {
                $r = $this->catalog->simulate($ref, $a, $ev);
                $row[] = ['state' => $r['state'], 'history' => $r['history']];
                $a = $r['state'];
            }
            $runs[] = $row;
        }

        return $this->expectedRuns[$id] = $runs;
    }
}
