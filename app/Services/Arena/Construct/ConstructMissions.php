<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Services\Arena\Construct\ConstructEvents as E;

/**
 * Lima misi debugging Construct 3. Semuanya hanya memakai variabel global, kondisi
 * System dan Keyboard, jadi proyek awalnya kecil dan muat di edisi gratis.
 */
final class ConstructMissions
{
    private const SHEET = 'Event sheet 1';

    /** @var list<array<string, mixed>>|null */
    private ?array $cachedMissions = null;

    /** @var array<string, mixed>|null */
    private ?array $cachedPractice = null;

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->cachedMissions ??= [
            $this->mission(
                id: 0,
                title: 'Skor koin',
                titleEn: 'Coin score',
                topic: 'Variabel',
                level: 'Mudah',
                goal: 'Setiap kali tombol Spasi ditekan, variabel skor harus bertambah 5. Skor awal 0 dan harus terus bertambah di setiap penekanan.',
                goalEn: 'Each time Space is pressed, the skor variable must increase by 5. It starts at 0 and must keep growing with every press.',
                starter: [
                    E::variable('skor', 0),
                    E::block([E::onKey(E::KEY_SPACE)], [E::set('skor', 5)]),
                ],
                solution: [
                    E::variable('skor', 0),
                    E::block([E::onKey(E::KEY_SPACE)], [E::add('skor', 5)]),
                ],
                scenarios: [
                    ['keys' => [], 'expect' => ['skor' => 0]],
                    ['keys' => [32], 'expect' => ['skor' => 5]],
                    ['keys' => [32, 32, 32], 'expect' => ['skor' => 15]],
                ],
            ),
            $this->mission(
                id: 1,
                title: 'Nyawa berkurang',
                titleEn: 'Losing a life',
                topic: 'Variabel',
                level: 'Mudah',
                goal: 'Setiap kali tombol Panah Bawah ditekan, variabel nyawa berkurang 1. Variabel energi tidak boleh ikut berubah. Nyawa awal 3 dan energi awal 3.',
                goalEn: 'Each time Down Arrow is pressed, the nyawa (lives) variable drops by 1. The energi variable must not change. Both start at 3.',
                starter: [
                    E::variable('nyawa', 3),
                    E::variable('energi', 3),
                    E::block([E::onKey(E::KEY_DOWN)], [E::subtract('energi', 1)]),
                ],
                solution: [
                    E::variable('nyawa', 3),
                    E::variable('energi', 3),
                    E::block([E::onKey(E::KEY_DOWN)], [E::subtract('nyawa', 1)]),
                ],
                scenarios: [
                    ['keys' => [], 'expect' => ['nyawa' => 3, 'energi' => 3]],
                    ['keys' => [40], 'expect' => ['nyawa' => 2, 'energi' => 3]],
                    ['keys' => [40, 40], 'expect' => ['nyawa' => 1, 'energi' => 3]],
                ],
            ),
            $this->mission(
                id: 2,
                title: 'Naik level',
                titleEn: 'Level up',
                topic: 'Kondisi',
                level: 'Sedang',
                goal: 'Setiap kali Spasi ditekan, tambah skor 10. Setelah skor bertambah, jika skor lebih dari 25 maka level menjadi 2. Level awal 1 dan skor awal 0.',
                goalEn: 'Each time Space is pressed, add 10 to skor. After the score grows, if skor is greater than 25 then level becomes 2. Level starts at 1 and skor at 0.',
                starter: [
                    E::variable('skor', 0),
                    E::variable('level', 1),
                    E::block(
                        [E::onKey(E::KEY_SPACE)],
                        [E::add('skor', 10)],
                        [E::block([E::compare('skor', E::LESS, 25)], [E::set('level', 2)])],
                    ),
                ],
                solution: [
                    E::variable('skor', 0),
                    E::variable('level', 1),
                    E::block(
                        [E::onKey(E::KEY_SPACE)],
                        [E::add('skor', 10)],
                        [E::block([E::compare('skor', E::GREATER, 25)], [E::set('level', 2)])],
                    ),
                ],
                scenarios: [
                    ['keys' => [32, 32], 'expect' => ['skor' => 20, 'level' => 1]],
                    ['keys' => [32, 32, 32], 'expect' => ['skor' => 30, 'level' => 2]],
                    ['keys' => [32, 32, 32, 32, 32], 'expect' => ['skor' => 50, 'level' => 2]],
                    ['keys' => [], 'expect' => ['skor' => 0, 'level' => 1]],
                ],
            ),
            $this->mission(
                id: 3,
                title: 'Roket meluncur',
                titleEn: 'Rocket launch',
                topic: 'Perulangan',
                level: 'Sedang',
                goal: 'Setiap kali Panah Kanan ditekan, ulangi 5 kali: tambah variabel jarak sebesar 3. Jadi satu penekanan menambah jarak 15.',
                goalEn: 'Each time Right Arrow is pressed, repeat 5 times: add 3 to the jarak (distance) variable. One press must add 15 in total.',
                starter: [
                    E::variable('jarak', 0),
                    E::block([E::onKey(E::KEY_RIGHT), E::repeat(4)], [E::add('jarak', 3)]),
                ],
                solution: [
                    E::variable('jarak', 0),
                    E::block([E::onKey(E::KEY_RIGHT), E::repeat(5)], [E::add('jarak', 3)]),
                ],
                scenarios: [
                    ['keys' => [], 'expect' => ['jarak' => 0]],
                    ['keys' => [39], 'expect' => ['jarak' => 15]],
                    ['keys' => [39, 39], 'expect' => ['jarak' => 30]],
                ],
            ),
            $this->mission(
                id: 4,
                title: 'Gerbang energi',
                titleEn: 'Energy gate',
                topic: 'Kondisi',
                level: 'Sulit',
                goal: 'Setiap kali Spasi ditekan, jika energi lebih dari 0 maka kurangi energi 1 dan tambah skor 10. Jika energi sudah 0, tidak ada yang berubah. Energi awal 3 dan skor awal 0.',
                goalEn: 'Each time Space is pressed, if energi is greater than 0 then subtract 1 from energi and add 10 to skor. When energi is already 0, nothing changes. energi starts at 3 and skor at 0.',
                starter: [
                    E::variable('skor', 0),
                    E::variable('energi', 3),
                    E::block(
                        [E::onKey(E::KEY_SPACE)],
                        [],
                        [E::block([E::compare('energi', E::GREATER_OR_EQUAL, 0)], [E::subtract('energi', 1), E::add('skor', 10)])],
                    ),
                ],
                solution: [
                    E::variable('skor', 0),
                    E::variable('energi', 3),
                    E::block(
                        [E::onKey(E::KEY_SPACE)],
                        [],
                        [E::block([E::compare('energi', E::GREATER, 0)], [E::subtract('energi', 1), E::add('skor', 10)])],
                    ),
                ],
                scenarios: [
                    ['keys' => [], 'expect' => ['skor' => 0, 'energi' => 3]],
                    ['keys' => [32, 32], 'expect' => ['skor' => 20, 'energi' => 1]],
                    ['keys' => [32, 32, 32], 'expect' => ['skor' => 30, 'energi' => 0]],
                    ['keys' => [32, 32, 32, 32, 32], 'expect' => ['skor' => 30, 'energi' => 0]],
                ],
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function practice(): array
    {
        return $this->cachedPractice ??= $this->mission(
            id: -1,
            title: 'Pemanasan langkah',
            titleEn: 'Step warm-up',
            topic: 'Variabel',
            level: 'Latihan',
            goal: 'Setiap kali tombol Panah Kanan ditekan, variabel langkah harus bertambah 15 (bukan berkurang). Langkah awal 0.',
            goalEn: 'Each time Right Arrow is pressed, the langkah (steps) variable must increase by 15, not decrease. It starts at 0.',
            starter: [
                E::variable('langkah', 0),
                E::block([E::onKey(E::KEY_RIGHT)], [E::subtract('langkah', 15)]),
            ],
            solution: [
                E::variable('langkah', 0),
                E::block([E::onKey(E::KEY_RIGHT)], [E::add('langkah', 15)]),
            ],
            scenarios: [
                ['keys' => [], 'expect' => ['langkah' => 0]],
                ['keys' => [39], 'expect' => ['langkah' => 15]],
                ['keys' => [39, 39], 'expect' => ['langkah' => 30]],
            ],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $id === -1 ? $this->practice() : ($this->all()[$id] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>  $starter
     * @param  list<array<string, mixed>>  $solution
     * @param  list<array{keys: list<int>, expect: array<string, int|float>}>  $scenarios
     * @return array<string, mixed>
     */
    private function mission(
        int $id,
        string $title,
        string $titleEn,
        string $topic,
        string $level,
        string $goal,
        string $goalEn,
        array $starter,
        array $solution,
        array $scenarios,
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'titleEn' => $titleEn,
            'topic' => $topic,
            'level' => $level,
            'goal' => $goal,
            'goalEn' => $goalEn,
            'starter' => E::sheet(self::SHEET, $starter),
            'solution' => E::sheet(self::SHEET, $solution),
            'scenarios' => $scenarios,
        ];
    }
}
