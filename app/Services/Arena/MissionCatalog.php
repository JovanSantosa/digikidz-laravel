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
    private const TRACE_MISSIONS = [4, 8];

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
            ['Bintang jatuh', 'Perulangan', 'Sedang', 'star', 'Saat bendera hijau diklik, bintang harus jatuh 3 kali. Tiap kali jatuh, nilai y berkurang 6.', 'bendera', [$repeat(2), $change('y', -6), $end]],
            ['Nyawa pesawat', 'Kondisi', 'Sedang', 'heart', 'Setiap kali spasi ditekan (pesawat tertabrak musuh), kurangi energi 1 hanya jika energi masih lebih dari 0. Energi tidak boleh turun di bawah 0.', 'spasi', [$cond('energi', '<', 0), $change('energi', -1), $end]],
            ['Berlian Nano', 'Variabel', 'Sedang', 'gem', 'Saat spasi ditekan (Nano menyentuh berlian), tambah skor 1 lalu pindahkan berlian ke x = 170 supaya muncul lagi di kanan.', 'spasi', [$change('energi', 1), $set('x', 170)]],
            ['Dinding labirin', 'Kondisi', 'Sulit', 'flag', 'Setiap kali spasi ditekan (pemain menyentuh dinding), jika x lebih dari 5, kurangi energi 1 lalu kembalikan pemain ke posisi awal x = -150. Jika x 5 atau kurang, semuanya tetap.', 'spasi', [$cond('x', '>', 5), $set('energi', -1), $set('x', -150), $end]],
            ['Balon beruntun', 'Perulangan', 'Sulit', 'bolt', 'Saat spasi ditekan, pecahkan 3 balon merah. Tiap balon menambah skor 2 dan menaikkan y sebesar 4.', 'spasi', [$repeat(3), $change('skor', 1), $change('y', 4), $end]],
            ['Game over', 'Kondisi', 'Sulit', 'bug', 'Setiap kali spasi ditekan (monster menyentuh pemain), kurangi energi 1. Jika energi menjadi tepat 0, skor kembali ke 0 (game over). Jika tidak, skor tetap.', 'spasi', [$change('energi', -1), $cond('energi', '>', 0), $set('skor', 0), $end]],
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
