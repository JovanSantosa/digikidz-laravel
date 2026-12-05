<?php

declare(strict_types=1);

namespace App\Services\Arena;

final class MissionCatalog
{
    /** @var list<string> */
    public const AXES = ['x', 'y', 'skor', 'energi', 'ukuran'];

    /** @var array<string, int> */
    public const INITIAL = [
        'x' => 0,
        'y' => 0,
        'skor' => 0,
        'energi' => 3,
        'ukuran' => 100,
    ];

    /** @var list<int> */
    private const TRACE_MISSIONS = [4, 5, 8];

    /** @var list<array<string, mixed>>|null */
    private ?array $cachedMissions = null;

    /**
     * @return list<array<string, mixed>>
     */
    public function missions(): array
    {
        if ($this->cachedMissions !== null) {
            return $this->cachedMissions;
        }

        $change = static fn (string $axis, int $n): array => ['kind' => 'change', 'value' => $axis, 'n' => $n];
        $set = static fn (string $axis, int $n): array => ['kind' => 'set', 'value' => $axis, 'n' => $n];
        $repeat = static fn (int $n): array => ['kind' => 'repeat', 'n' => $n];
        $cond = static fn (string $axis, string $op, int $n): array => ['kind' => 'if', 'value' => $axis, 'op' => $op, 'n' => $n];
        $end = ['kind' => 'end'];

        $rows = [
            ['Robot tersesat', 'Gerakan', 'Mudah', 'robot', 'Setiap kali panah kanan ditekan, robot harus bergeser 10 langkah ke kanan. Tingginya tetap.', 'kanan', [$change('x', -10)]],
            ['Koin kosmik', 'Variabel', 'Mudah', 'coin', 'Setiap kali spasi ditekan untuk mengambil koin, tambah skor sebanyak 5. Koin berikutnya harus menambah skor lagi.', 'spasi', [$set('skor', 5)]],
            ['Roket meluncur', 'Gerakan', 'Mudah', 'rocket', 'Setiap kali panah atas ditekan, roket harus naik 20 langkah tanpa bergeser ke samping.', 'atas', [$change('x', 20)]],
            ['Portal bintang', 'Koordinat', 'Mudah', 'portal', 'Saat bendera hijau diklik, pindahkan portal ke koordinat x = 30 dan y = 20, dari posisi awal mana pun.', 'bendera', [$set('x', 30), $set('x', 20)]],
            ['Kristal raksasa', 'Tampilan', 'Sedang', 'gem', 'Saat bendera hijau diklik, atur ukuran kristal menjadi 100%, lalu perbesar 10 poin persentase sebanyak 3 kali hingga 130%.', 'bendera', [$set('ukuran', 100), $repeat(2), $change('ukuran', 10), $end]],
            ['Orbit bintang', 'Perulangan', 'Sedang', 'star', 'Saat spasi ditekan, bintang harus bergerak 4 kali. Tiap langkah menambah x sebesar 5 dan y sebesar 2.', 'spasi', [$repeat(4), $change('x', 5), $change('y', -2), $end]],
            ['Bug penjaga', 'Kondisi', 'Sedang', 'bug', 'Setiap kali spasi ditekan, tambah skor 3 hanya jika posisi x lebih besar dari 0. Di tengah atau di kiri, skor tetap.', 'spasi', [$cond('x', '<', 0), $change('skor', 3), $end]],
            ['Energi ekstra', 'Kondisi', 'Sulit', 'heart', 'Setiap kali spasi ditekan, tambah energi 1 hanya jika energi kurang dari 5. Energi penuh harus tetap 5.', 'spasi', [$cond('energi', '>', 5), $change('energi', 1), $end]],
            ['Kilatan ganda', 'Perulangan', 'Sulit', 'bolt', 'Saat panah kanan ditekan, lakukan 2 langkah. Di tiap langkah, geser 10 ke kanan dan tambah skor 1.', 'kanan', [$repeat(2), $change('x', 10), $change('skor', -1), $end]],
            ['Gerbang akhir', 'Kondisi', 'Sulit', 'flag', 'Saat spasi ditekan, jika skor lebih dari 9, pindahkan bendera ke x = 40 dan tambah energi 2. Jika skor 9 atau kurang, semuanya tetap.', 'spasi', [$cond('skor', '>', 10), $set('x', 40), $change('energi', 2), $end]],
        ];

        $result = [];
        foreach ($rows as $i => [$title, $topic, $level, $art, $goal, $event, $blocks]) {
            $result[] = [
                'id' => $i,
                'title' => $title,
                'topic' => $topic,
                'level' => $level,
                'art' => $art,
                'goal' => $goal,
                'event' => $event,
                'blocks' => $blocks,
            ];
        }

        return $this->cachedMissions = $result;
    }

    public function usesTrace(int $id): bool
    {
        return in_array($id, self::TRACE_MISSIONS, true);
    }

    public function find(int $id): ?array
    {
        return $this->missions()[$id] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function practice(): array
    {
        return [
            'id' => -1,
            'title' => 'Pemanasan robot',
            'topic' => 'Gerakan',
            'level' => 'Latihan',
            'art' => 'robot',
            'goal' => 'Klik bendera hijau agar robot maju 15 langkah ke kanan. Perbaiki angka pada blok lalu jalankan kembali.',
            'event' => 'bendera',
            'blocks' => [['kind' => 'change', 'value' => 'x', 'n' => -15]],
        ];
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array{event: string, blocks: list<array<string, mixed>>}
     */
    public function fresh(array $mission): array
    {
        return [
            'event' => $mission['event'],
            'blocks' => array_map(static fn (array $b): array => $b, $mission['blocks']),
        ];
    }

    public function valid(?array $mission, mixed $program): bool
    {
        if (! is_array($program)
            || ! in_array($program['event'] ?? null, ['kanan', 'spasi', 'atas', 'bendera'], true)
            || ! isset($program['blocks'])
            || ! is_array($program['blocks'])
            || ! array_is_list($program['blocks'])
            || count($program['blocks']) > 80) {
            return false;
        }

        $depth = 0;
        foreach ($program['blocks'] as $b) {
            if (! is_array($b)) {
                return false;
            }
            $kind = $b['kind'] ?? null;
            if ($kind === 'end') {
                if (--$depth < 0) {
                    return false;
                }

                continue;
            }
            $n = $b['n'] ?? null;
            if (! is_int($n) || abs($n) > 180) {
                return false;
            }
            if ($kind === 'repeat') {
                if ($n < 0 || $n > 12) {
                    return false;
                }
            } else {
                if (! in_array($b['value'] ?? null, self::AXES, true)) {
                    return false;
                }
                if ($kind === 'if') {
                    if (! in_array($b['op'] ?? null, ['<', '=', '>'], true)) {
                        return false;
                    }
                } elseif (! in_array($kind, ['set', 'change'], true)
                    || ! in_array($b['mode'] ?? $kind, ['set', 'change'], true)) {
                    return false;
                }
            }
            if (($kind === 'repeat' || $kind === 'if') && ++$depth > 10) {
                return false;
            }
        }

        return $depth === 0;
    }

    /**
     * @param  array{event: string, blocks: list<array<string, mixed>>}  $program
     * @param  array<string, int|float>  $state
     * @return array{state: array<string, int|float>, history: list<array<string, int|float>>, truncated: bool}
     */
    public function simulate(array $program, array $state, string $event): array
    {
        $history = [];
        $s = $state;
        $steps = 0;
        $truncated = false;

        $apply = null;
        $apply = static function (int $from, int $to) use (&$apply, &$s, &$history, &$steps, &$truncated, $program): void {
            $blocks = $program['blocks'];
            for ($i = $from; $i < $to; $i++) {
                if (++$steps > 512) {
                    $truncated = true;

                    return;
                }
                $b = $blocks[$i];
                $kind = $b['kind'];
                if ($kind === 'repeat' || $kind === 'if') {
                    $j = $i + 1;
                    $depth = 1;
                    for (; $j < $to; $j++) {
                        $k = $blocks[$j]['kind'];
                        if ($k === 'end' && --$depth === 0) {
                            break;
                        }
                        if ($k === 'if' || $k === 'repeat') {
                            $depth++;
                        }
                    }
                    if ($kind === 'repeat') {
                        $loops = (int) $b['n'];
                    } else {
                        $val = $s[$b['value']];
                        $loops = match ($b['op']) {
                            '<' => $val < $b['n'] ? 1 : 0,
                            '>' => $val > $b['n'] ? 1 : 0,
                            default => $val == $b['n'] ? 1 : 0,
                        };
                    }
                    for ($n = 0; $n < $loops && ! $truncated; $n++) {
                        $apply($i + 1, $j);
                    }
                    $i = $j;
                } elseif ($kind !== 'end') {
                    $mode = $b['mode'] ?? $kind;
                    $axis = $b['value'];
                    $s[$axis] = $mode === 'set' ? $b['n'] : $s[$axis] + $b['n'];
                    $history[] = $s;
                }
            }
        };

        if ($program['event'] === $event) {
            $apply(0, count($program['blocks']));
        }

        return [
            'state' => $s,
            'history' => $history,
            'truncated' => $truncated,
        ];
    }
}
