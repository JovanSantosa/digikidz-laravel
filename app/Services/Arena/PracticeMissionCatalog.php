<?php

declare(strict_types=1);

namespace App\Services\Arena;

/**
 * Lima soal latihan Scratch yang sangat sederhana: satu bug, satu blok. Dipakai oleh peserta
 * sesi latihan; susunan data dan aturan penilaiannya sama dengan MissionCatalog.
 */
final class PracticeMissionCatalog extends MissionCatalog
{
    public const COSTUME_MISSION = 2;

    public const COSTUME_SCENARIO = 'latihanKostum';

    /**
     * Perbaikan satu blok untuk tiap soal latihan (kunci jawaban).
     *
     * @var list<array<string, mixed>>
     */
    public const FIXES = [
        ['i' => 0, 'n' => 20],
        ['i' => 0, 'n' => -15],
        ['i' => 0, 'mode' => 'change'],
        ['i' => 0, 'value' => 'y'],
        ['i' => 0, 'mode' => 'set'],
    ];

    public function scenarioKey(int $id): ?string
    {
        return $id === self::COSTUME_MISSION ? self::COSTUME_SCENARIO : null;
    }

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

        $rows = [
            ['Geser Kanan', 'Move Right', 'robot', 'Setiap kali panah kanan ditekan, robot harus bergeser 20 langkah ke kanan.', 'Each time you press the right arrow, move the robot 20 steps to the right.', 'kanan', [$change('x', -20)]],
            ['Geser Kiri', 'Move Left', 'robot', 'Saat bendera hijau diklik, robot harus bergeser 15 langkah ke kiri.', 'When the green flag is clicked, move the robot 15 steps to the left.', 'bendera', [$change('x', 15)]],
            ['Ganti Kostum', 'Change Costume', 'star', 'Setiap kali spasi ditekan, kostum harus berganti ke kostum berikutnya.', 'Each time you press space, switch to the next costume.', 'spasi', [$set('kostum', 1)]],
            ['Naik ke Atas', 'Go Up', 'rocket', 'Setiap kali panah atas ditekan, roket harus naik 10 langkah (sumbu y).', 'Each time you press the up arrow, move the rocket up 10 steps (y axis).', 'atas', [$change('x', 10)]],
            ['Mulai dari Skor 0', 'Start at Score 0', 'flag', 'Saat bendera hijau diklik, skor harus selalu menjadi 0.', 'When the green flag is clicked, the score (skor) must always become 0.', 'bendera', [$change('skor', 0)]],
        ];

        $result = [];
        foreach ($rows as $i => [$title, $titleEn, $art, $goal, $goalEn, $event, $blocks]) {
            $result[] = [
                'id' => $i,
                'title' => $title,
                'titleEn' => $titleEn,
                'topic' => 'Latihan',
                'level' => 'Latihan',
                'art' => $art,
                'goal' => $goal,
                'goalEn' => $goalEn,
                'event' => $event,
                'blocks' => $blocks,
                ...($i === self::COSTUME_MISSION ? ['scenario' => self::COSTUME_SCENARIO] : []),
            ];
        }

        return $this->cachedMissions = $result;
    }
}
