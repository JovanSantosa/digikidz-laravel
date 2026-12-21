<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Services\Arena\Vm\ScratchVmJudge;

class MissionCatalog
{
    /** @var list<string> */
    public const AXES = ['x', 'y', 'skor', 'energi', 'ukuran', 'waktu', 'level', 'kostum', 'latar'];

    /** @var array<string, int> */
    public const INITIAL = [
        'x' => 0,
        'y' => 0,
        'skor' => 0,
        'energi' => 3,
        'ukuran' => 100,
        'waktu' => 0,
        'level' => 1,
        'kostum' => 1,
        'latar' => 1,
    ];

    /** @var list<int> */
    private const TRACE_MISSIONS = [5];

    /** @var list<array<string, mixed>>|null */
    protected ?array $cachedMissions = null;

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
            ['Gerakan Robot', 'Gerakan', 'Mudah', 'robot', 'Setiap kali panah kanan ditekan, robot harus bergeser 10 langkah ke kanan.', 'kanan', [$change('x', -10)]],
            ['Menambah Skor', 'Variabel', 'Mudah', 'coin', 'Setiap kali spasi ditekan untuk mengambil koin, tambah skor sebanyak 5. Koin berikutnya harus menambah skor lagi.', 'spasi', [$set('skor', 5)]],
            ['Gerakan Roket', 'Gerakan', 'Mudah', 'rocket', 'Setiap kali panah atas ditekan, roket harus naik 20 langkah.', 'atas', [$change('x', 20)]],
            ['Posisi Awal', 'Koordinat', 'Mudah', 'portal', 'Saat bendera hijau diklik, pindahkan portal ke koordinat x = 30 dan y = 20, dari posisi awal mana pun.', 'bendera', [$set('x', 30), $set('x', 20)]],
            ['Skor dan Waktu Awal', 'Variabel', 'Mudah', 'flag', 'Saat bendera hijau diklik, game harus selalu dimulai dengan skor 0 dan waktu 30.', 'bendera', [$set('skor', 0), $change('waktu', 30)]],
            ['Mengumpulkan Koin', 'Perulangan', 'Sedang', 'coin', 'Karakter bisa digerakkan dengan tombol panah. Setiap kali karakter menyentuh koin: koin harus menghilang, skor bertambah 10, lalu koin muncul lagi di posisi acak.', 'spasi', [$repeat(2), $change('skor', 10), $end]],
            ['Hitung Mundur', 'Kondisi', 'Sedang', 'bolt', 'Saat game dimulai (bendera hijau diklik), waktu berkurang 1 setiap detik. Saat waktu mencapai 0, hitungan harus berhenti dan waktu tidak boleh kurang dari 0.', 'spasi', [$cond('waktu', '<', 0), $change('waktu', -1), $end]],
            ['Ekspresi Karakter', 'Kondisi', 'Sedang', 'bug', 'Kirby bisa digerakkan dengan tombol panah. Buat skrip agar saat Kirby menyentuh pedang kostumnya menjadi Sword Kirby (memegang pedang), dan saat menyentuh palu kostumnya menjadi Hammer Kirby (memegang palu).', 'spasi', [$cond('skor', '>', 9), $change('kostum', 2), $end]],
            ['Berganti Latar', 'Variabel', 'Mudah', 'star', 'Latar berganti sesuai kondisi, tetapi urutannya tertukar. Perbaiki agar: game dibuka → START, game dimulai (tombol Mulai diklik) → ARENA, waktu habis → GAME OVER, skor mencapai 5 → GAME WIN. Skor didapat dengan mengumpulkan koin memakai karakter.', 'spasi', [$set('latar', 3), $set('kostum', 1)]],
            ['Naik Level', 'Kondisi', 'Sulit', 'gem', 'Karakter bisa digerakkan dengan tombol panah. Saat karakter mengumpulkan 5 berlian, pintu terbuka (kostum Terbuka) dan penjaga menghilang.', 'spasi', [$cond('skor', '>', 9), $change('level', 1), $change('skor', 0), $end]],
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

    /**
     * Kunci skenario penilai Scratch VM untuk misi ini, atau null bila dinilai dengan penilai blok.
     */
    public function scenarioKey(int $id): ?string
    {
        return ScratchVmJudge::handles($id) ? (string) $id : null;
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
