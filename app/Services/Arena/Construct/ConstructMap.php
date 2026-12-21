<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Services\Arena\Construct\ConstructEvents as E;

/**
 * Membangun proyek Construct 3 (.c3p): satu proyek berisi sepuluh layout misi, masing-masing dengan
 * objek, sprite, dan latar lengkap. Versi "starter" mengandung bug; versi "solution" adalah kunci jawaban.
 */
final class ConstructMap
{
    public const VIEWPORT = [960, 540];

    /** Warna dasar layer latar (0 sampai 1), supaya latar tetap berwarna walau gambar ubinnya belum tampil. */
    private const SKY = [
        'LatarLangit' => [0.49, 0.79, 0.96],
        'LatarMalam' => [0.18, 0.2, 0.35],
        'LatarRumput' => [0.41, 0.75, 0.31],
        'LatarAspal' => [0.44, 0.45, 0.5],
    ];

    public function __construct(private readonly ConstructProject $project) {}

    /**
     * @param  'starter'|'solution'  $variant
     */
    public function competition(string $variant): string
    {
        $fixed = $variant === 'solution';
        $layouts = [];
        $sheets = [];
        foreach ($this->missions($fixed) as $mission) {
            $layouts[] = $mission['layout'];
            $sheets[] = $mission['sheet'];
        }

        return $this->project->write([
            'viewport' => self::VIEWPORT,
            'types' => $this->types($fixed),
            'layouts' => $layouts,
            'sheets' => $sheets,
            'firstLayout' => 'Misi 01',
        ], 'DIGIKIDZ - Debug Arena Construct');
    }

    /**
     * @param  'starter'|'solution'  $variant
     */
    public function practice(string $variant): string
    {
        $fixed = $variant === 'solution';
        $mission = $this->coinMission($fixed, 'Latihan', 'Latihan');

        return $this->project->write([
            'viewport' => self::VIEWPORT,
            'types' => array_intersect_key($this->types($fixed), array_flip(['Digi1', 'Koin1', 'Skor1', 'Soal', 'PapanSoal', 'LatarRumput'])),
            'layouts' => [$mission['layout']],
            'sheets' => [$mission['sheet']],
            'firstLayout' => 'Latihan',
        ], 'DIGIKIDZ - Latihan Construct');
    }

    /**
     * Proyek latihan: tiga layout soal yang sangat sederhana (tombol start, platform solid, musuh dan nyawa).
     *
     * @param  'starter'|'solution'  $variant
     */
    public function practiceSet(string $variant): string
    {
        $fixed = $variant === 'solution';
        $missions = [$this->practiceStartMission($fixed), $this->practicePlatformMission($fixed), $this->practiceEnemyMission($fixed)];
        $layouts = [];
        $sheets = [];
        foreach ($missions as $mission) {
            foreach ($mission as $part) {
                $layouts[] = $part['layout'];
                $sheets[] = $part['sheet'];
            }
        }

        return $this->project->write([
            'viewport' => self::VIEWPORT,
            'types' => $this->practiceTypes($fixed),
            'layouts' => $layouts,
            'sheets' => $sheets,
            'firstLayout' => 'Latihan 1',
        ], 'DIGIKIDZ - Latihan Construct');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function practiceTypes(bool $fixed): array
    {
        $sprite = static fn (string $art, array $behaviors = [], array $extra = []): array => ['plugin' => 'Sprite', 'art' => $art, 'behaviors' => $behaviors] + $extra;

        return [
            'LatarLangit' => ['plugin' => 'TiledBg', 'art' => 'langit'],
            'LatarRumput' => ['plugin' => 'TiledBg', 'art' => 'rumput'],
            'Soal' => ['plugin' => 'Text'],
            'PapanSoal' => ['plugin' => 'Sprite', 'art' => 'papan-soal', 'behaviors' => []],
            'TeksLayar' => ['plugin' => 'Text'],
            'TeksNyawa' => ['plugin' => 'Text'],
            'TombolStart' => $sprite('kotak'),
            'Digi' => $sprite('digi', [['Platform', 'Platform']]),
            'Lantai' => $sprite('lantai', [['solid', 'Solid']]),
            'Papan' => $sprite('lantai', $fixed ? [['solid', 'Solid']] : []),
            'Pemain' => $sprite('digi'),
            'Musuh' => $sprite('peluru', [['Bullet', 'Bullet']]),
            'Dinding' => $sprite('dinding', [['solid', 'Solid']]),
        ];
    }

    /**
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function practiceStartMission(bool $fixed): array
    {
        $start = $this->mission('Latihan 1', 'Latihan1', 'LatarLangit', 960, 540, [
            ['type' => 'TeksLayar', 'x' => 300, 'y' => 150, 'w' => 360, 'h' => 60, 'text' => 'GAME DIGI', 'size' => 40],
            $this->inst('TombolStart', 480, 330, 220, 70),
            ['type' => 'TeksLayar', 'x' => 400, 'y' => 305, 'w' => 200, 'h' => 60, 'text' => 'START', 'size' => 40],
        ], [
            E::comment('Soal latihan: tombol START.'),
            E::block([E::onObjectClicked('TombolStart')], [E::goToLayout($fixed ? 'Latihan 1 Game' : 'Latihan 1')]),
        ]);
        $game = $this->mission('Latihan 1 Game', 'Latihan1Game', 'LatarRumput', 960, 540, [
            ['type' => 'TeksLayar', 'x' => 280, 'y' => 240, 'w' => 420, 'h' => 60, 'text' => 'GAME DIMULAI!', 'size' => 40],
        ], [E::comment('Layar game.')], false);

        return [$start, $game];
    }

    /**
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function practicePlatformMission(bool $fixed): array
    {
        return [$this->mission('Latihan 2', 'Latihan2', 'LatarLangit', 960, 540, [
            $this->inst('Lantai', 480, 528, 960, 24),
            $this->inst('Papan', 480, 380, 260, 24),
            $this->inst('Digi', 480, 250, 48, 78),
        ], [
            E::comment('Soal latihan: Digi berdiri di atas Papan.'),
        ])];
    }

    /**
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function practiceEnemyMission(bool $fixed): array
    {
        $enemy = $this->inst('Musuh', 480, 488, 56, 56);
        $enemy['behaviors'] = ['Bullet' => ['speed' => 140, 'bounce-off-solids' => true]];

        return [$this->mission('Latihan 3', 'Latihan3', 'LatarRumput', 960, 540, [
            $this->inst('Lantai', 480, 528, 960, 24),
            $this->inst('Dinding', 140, 456, 30, 120),
            $this->inst('Dinding', 820, 456, 30, 120),
            $enemy,
            $this->inst('Pemain', 300, 477, 48, 78),
            $this->label('TeksNyawa', 16, 12, 'Nyawa: 3'),
        ], [
            E::comment('Soal latihan: musuh berpatroli kiri kanan; mengenai Digi mengurangi Nyawa.'),
            E::variable('Nyawa', 3),
            E::block(
                [E::onCollision('Musuh', 'Pemain')],
                [$fixed ? E::subtract('Nyawa', 1) : E::add('Nyawa', 1), E::setText('TeksNyawa', '"Nyawa: " & Nyawa')],
            ),
        ])];
    }

    // --- Jenis objek ---------------------------------------------------------------------------

    /**
     * @return array<string, array<string, mixed>>
     */
    private function types(bool $fixed): array
    {
        $sprite = static fn (string $art, array $behaviors = [], array $extra = []): array => ['plugin' => 'Sprite', 'art' => $art, 'behaviors' => $behaviors] + $extra;
        $tiled = static fn (string $art): array => ['plugin' => 'TiledBg', 'art' => $art];
        $text = ['plugin' => 'Text'];
        $cannon = ['origin' => [0.15, 0.5], 'points' => [[0.97, 0.5]]];

        return [
            'LatarRumput' => $tiled('rumput'),
            'LatarAspal' => $tiled('aspal'),
            'LatarMalam' => $tiled('malam'),
            'LatarLangit' => $tiled('langit'),
            'Soal' => $text,
            'PapanSoal' => $sprite('papan-soal'),

            'Digi1' => $sprite('digi', [['EightDir', '8Direction']]),
            'Koin1' => $sprite('koin'),
            'Skor1' => $text,

            'Digi2' => $sprite('digi', [['Platform', 'Platform']]),
            'Lantai2' => $sprite('lantai', [['solid', 'Solid']]),
            'Papan2' => $sprite('lantai', $fixed ? [['jumpthru', 'Jumpthru']] : []),

            'Tobi3' => $sprite('tobi', [['Platform', 'Platform']], ['animations' => ['Idle' => 'tobi-idle', 'Walk' => 'tobi-walk', 'Jump' => 'tobi-jump']]),
            'Lantai3' => $sprite('lantai', [['solid', 'Solid']]),

            'Awan4' => $sprite('awan'),
            'Pohon4' => $sprite('pohon'),
            'Batu4' => $sprite('batu'),
            'Digi4' => $sprite('digi', $fixed ? [['Platform', 'Platform'], ['scrollto', 'ScrollTo']] : [['Platform', 'Platform']]),
            'Lantai4' => $sprite('lantai', [['solid', 'Solid']]),

            'TeksWaktu5' => $text,

            'Meriam6' => $sprite('meriam', [], $cannon),
            'Peluru6' => $sprite('peluru', [['Bullet', 'Bullet']]),
            'Papan6' => $sprite('lantai', [], ['instVars' => [['Jatuh', 'number', 0]]]),

            'Meriam7' => $sprite('meriam', [], $cannon),
            'Peluru7' => $sprite('peluru', [['Bullet', 'Bullet']]),
            'Digi7' => $sprite('digi'),
            'Tembok7' => $sprite('dinding'),
            'TeksNyawa7' => $text,

            'Mobil8' => $sprite('mobil', [['Car', 'Car']]),
            'TembokJalan' => $sprite('tembok', $fixed ? [['solid', 'Solid']] : []),

            'Digi9' => $sprite('digi', [['EightDir', '8Direction']]),
            'Koin9' => $sprite('koin'),
            'TombolStart' => $sprite('kotak'),
            'TombolUlangi' => $sprite('kotak'),
            'TeksLayar' => $text,
            'TeksSkor9' => $text,
            'TeksWaktu9' => $text,

            'Meriam10' => $sprite('meriam', [], $cannon),
            'Peluru10' => $sprite('peluru', [['Bullet', 'Bullet']]),
        ];
    }

    // --- Misi -------------------------------------------------------------------------------------

    /**
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function missions(bool $fixed): array
    {
        return array_merge([
            $this->coinMission($fixed, 'Misi 01', 'Misi01'),
            $this->platformMission($fixed),
            $this->animationMission($fixed),
            $this->cameraMission($fixed),
            $this->countdownMission($fixed),
            $this->fallingMission($fixed),
            $this->livesMission($fixed),
            $this->wallMission($fixed),
        ], $this->flowMissions($fixed), [$this->cannonMission($fixed)]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function coinMission(bool $fixed, string $layout, string $sheet): array
    {
        $coins = $layout === 'Latihan' ? [[560, 270]] : [[400, 270], [560, 180], [720, 360]];
        $instances = [$this->inst('Digi1', 120, 270, 48, 78)];
        foreach ($coins as [$x, $y]) {
            $instances[] = $this->inst('Koin1', $x, $y, 32, 32);
        }
        $instances[] = $this->label('Skor1', 16, 12, 'Skor: 0');

        return $this->mission($layout, $sheet, 'LatarRumput', 960, 540, $instances, [
            E::comment('Misi: Digi mengambil koin. Skor bertambah 10 dan koin hilang.'),
            E::variable('SkorKoin', 0),
            E::block(
                [E::onCollision('Digi1', 'Koin1')],
                [
                    E::add('SkorKoin', 10),
                    E::destroy($fixed ? 'Koin1' : 'Digi1'),
                    E::setText('Skor1', '"Skor: " & SkorKoin'),
                ],
            ),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function platformMission(bool $fixed): array
    {
        return $this->mission('Misi 02', 'Misi02', 'LatarLangit', 960, 540, [
            $this->inst('Lantai2', 480, 528, 960, 24),
            $this->inst('Papan2', 260, 400, 200, 24),
            $this->inst('Papan2', 660, 300, 200, 24),
            $this->inst('Digi2', 260, 330, 48, 78),
        ], [
            E::comment('Misi: Digi berdiri di atas platform. Periksa perilaku objek Papan2.'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function animationMission(bool $fixed): array
    {
        $on = static fn (string $id, bool $inverted = false): array => E::condition($id, 'Tobi3', [], $inverted) + ['behaviorType' => 'Platform'];
        $play = static fn (string $name): array => E::action('set-animation', 'Tobi3', ['animation' => '"'.$name.'"', 'from' => 'current-frame']);

        return $this->mission('Misi 03', 'Misi03', 'LatarLangit', 960, 540, [
            $this->inst('Lantai3', 480, 528, 960, 24),
            $this->inst('Tobi3', 200, 465, 54, 72),
        ], [
            E::comment('Misi: animasi Tobi harus sesuai gerakannya (Idle, Walk, Jump). Jalan: panah kiri/kanan. Lompat: panah atas.'),
            E::block([$on('is-on-floor'), $on('is-moving')], [$play($fixed ? 'Walk' : 'Jump')]),
            E::block([$on('is-on-floor'), $on('is-moving', true)], [$play('Idle')]),
            E::block([$on('is-on-floor', true)], [$play($fixed ? 'Jump' : 'Walk')]),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function cameraMission(bool $fixed): array
    {
        $scenery = [];
        foreach ([300, 900, 1500, 2100] as $x) {
            $scenery[] = $this->inst('Awan4', $x, 110 + ($x % 600) / 10, 120, 60);
        }
        foreach ([380, 760, 1180, 1560, 1960, 2300] as $x) {
            $scenery[] = $this->inst('Pohon4', $x, 446, 80, 140);
        }
        foreach ([600, 1350, 2150] as $x) {
            $scenery[] = $this->inst('Batu4', $x, 496, 70, 40);
        }

        return $this->mission('Misi 04', 'Misi04', 'LatarLangit', 2400, 540, [
            $this->inst('Lantai4', 1200, 528, 2400, 24),
            $this->inst('Digi4', 100, 470, 48, 78),
        ], [
            E::comment('Misi: kamera mengikuti Digi. Periksa perilaku objek Digi4.'),
        ], true, $scenery);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function countdownMission(bool $fixed): array
    {
        $conditions = [E::everySeconds(1)];
        if ($fixed) {
            $conditions[] = E::compare('Waktu', E::GREATER, 0);
        }

        return $this->mission('Misi 05', 'Misi05', 'LatarMalam', 960, 540, [
            ['type' => 'TeksWaktu5', 'x' => 16, 'y' => 12, 'w' => 400, 'h' => 60, 'text' => 'Waktu: '.($fixed ? 60 : 30), 'size' => 40],
        ], [
            E::comment('Misi: timer mundur dari 60 dan berhenti di 0.'),
            E::variable('Waktu', $fixed ? 60 : 30),
            E::block($conditions, [E::subtract('Waktu', 1), E::setText('TeksWaktu5', '"Waktu: " & Waktu')]),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function fallingMission(bool $fixed): array
    {
        $bullet = $this->inst('Peluru6', -200, -200, 24, 24);
        $bullet['behaviors'] = ['Bullet' => ['speed' => 600]];
        $boards = [];
        foreach ([[330, 380], [540, 220], [760, 380]] as [$x, $y]) {
            $board = $this->inst('Papan6', $x, $y, 180, 24);
            $board['collisions'] = $fixed;
            $boards[] = $board;
        }

        return $this->mission('Misi 06', 'Misi06', 'LatarMalam', 960, 540, [
            $this->inst('Meriam6', 80, 480, 150, 56),
            ...$boards,
            $bullet,
        ], [
            E::comment('Misi: platform yang terkena peluru harus jatuh. Variabel objek Jatuh = 1 berarti platform sedang jatuh.'),
            E::block([E::onStart()], [E::destroy('Peluru6')]),
            E::block([E::onClick()], [E::angleToward('Meriam6', 'Mouse.X', 'Mouse.Y'), E::spawn('Meriam6', 'Peluru6', 'Main', 1)]),
            E::block(
                [E::onCollision('Peluru6', 'Papan6')],
                [E::action('set-instvar-value', 'Papan6', ['instance-variable' => 'Jatuh', 'value' => '1']), E::destroy('Peluru6')],
            ),
            E::block(
                [E::condition('compare-instance-variable', 'Papan6', ['instance-variable' => 'Jatuh', 'comparison' => E::EQUAL, 'value' => '1'])],
                [E::action('set-y', 'Papan6', ['y' => 'Papan6.Y + 8'])],
            ),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function livesMission(bool $fixed): array
    {
        $bullet = $this->inst('Peluru7', -200, -200, 24, 24);
        $bullet['behaviors'] = ['Bullet' => ['speed' => 600]];

        return $this->mission('Misi 07', 'Misi07', 'LatarMalam', 960, 540, [
            $this->inst('Meriam7', 120, 400, 150, 56),
            $this->inst('Digi7', 700, 400, 48, 78),
            $this->inst('Tembok7', 900, 250, 40, 200),
            $bullet,
            $this->label('TeksNyawa7', 16, 12, 'Nyawa: 3'),
        ], [
            E::comment('Misi: peluru yang mengenai Digi mengurangi nyawa; di nyawa 0 Digi dihapus supaya nyawa tidak negatif (sudah disediakan). Klik layar untuk menembak.'),
            E::variable('Nyawa', 3),
            E::block([E::onStart()], [E::destroy('Peluru7')]),
            E::block([E::onClick()], [E::angleToward('Meriam7', 'Mouse.X', 'Mouse.Y'), E::spawn('Meriam7', 'Peluru7', 'Main', 1)]),
            E::block(
                [E::onCollision('Peluru7', $fixed ? 'Digi7' : 'Tembok7')],
                [E::subtract('Nyawa', 1), E::destroy('Peluru7'), E::setText('TeksNyawa7', '"Nyawa: " & Nyawa')],
            ),
            E::block([E::compare('Nyawa', E::LESS_OR_EQUAL, 0)], [E::destroy('Digi7')]),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function wallMission(bool $fixed): array
    {
        return $this->mission('Misi 08', 'Misi08', 'LatarAspal', 960, 540, [
            $this->inst('Mobil8', 160, 270, 96, 48),
            $this->inst('TembokJalan', 640, 270, 40, 320),
        ], [
            E::comment('Misi: mobil harus berhenti di depan tembok. Periksa perilaku objek TembokJalan.'),
        ]);
    }

    /**
     * Misi 09 memakai empat layout: start, game, menang, dan kalah.
     *
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function flowMissions(bool $fixed): array
    {
        $title = static fn (string $text, int $x, int $y, int $w): array => ['type' => 'TeksLayar', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => 60, 'text' => $text, 'size' => 40];
        $button = fn (string $type, string $caption): array => [$this->inst($type, 480, 330, 220, 70), $title($caption, 400, 305, 200)];

        $coins = [];
        foreach ([[300, 150], [420, 400], [540, 200], [660, 420], [780, 260]] as [$x, $y]) {
            $coins[] = $this->inst('Koin9', $x, $y, 32, 32);
        }

        $start = $this->mission('Misi 09', 'Misi09', 'LatarLangit', 960, 540, array_merge([$title('GAME DIGI', 300, 150, 360)], $button('TombolStart', 'START')), [
            E::comment('Misi: alur permainan. Layout ini adalah layar start; game ada di layout "Misi 09 Game".'),
            E::block([E::onObjectClicked('TombolStart')], [E::goToLayout('Misi 09 Game')]),
        ]);

        $game = $this->mission('Misi 09 Game', 'Misi09Game', 'LatarRumput', 960, 540, array_merge([$this->inst('Digi9', 120, 270, 48, 78)], $coins, [
            $this->label('TeksSkor9', 16, 12, 'Skor: 0'),
            ['type' => 'TeksWaktu9', 'x' => 700, 'y' => 12, 'w' => 260, 'h' => 36, 'text' => 'Waktu: 12', 'size' => 24],
        ]), [
            E::comment('Game: kumpulkan 5 koin sebelum Waktu habis.'),
            E::variable('SkorGame', 0),
            E::variable('WaktuGame', 12),
            E::block([E::onStart()], [E::set('SkorGame', 0), E::set('WaktuGame', 12), E::setText('TeksSkor9', '"Skor: " & SkorGame'), E::setText('TeksWaktu9', '"Waktu: " & WaktuGame')]),
            E::block([E::onCollision('Digi9', 'Koin9')], [E::add('SkorGame', 1), E::destroy('Koin9'), E::setText('TeksSkor9', '"Skor: " & SkorGame')]),
            E::block([E::everySeconds(1), E::compare('WaktuGame', E::GREATER, 0)], [E::subtract('WaktuGame', 1), E::setText('TeksWaktu9', '"Waktu: " & WaktuGame')]),
            E::block([E::compare('SkorGame', $fixed ? E::GREATER_OR_EQUAL : E::GREATER, 5)], [E::goToLayout('Misi 09 Menang')]),
            E::block([E::compare('WaktuGame', E::LESS_OR_EQUAL, 0)], [E::goToLayout('Misi 09 Kalah')]),
        ], false);

        $win = $this->mission('Misi 09 Menang', 'Misi09Menang', 'LatarMalam', 960, 540, array_merge([$title('KAMU MENANG!', 260, 150, 460)], $button('TombolUlangi', 'ULANGI')), [
            E::comment('Layar menang: ULANGI kembali ke layar start.'),
            E::block([E::onObjectClicked('TombolUlangi')], [E::goToLayout($fixed ? 'Misi 09' : 'Misi 09 Game')]),
        ], false);

        $lose = $this->mission('Misi 09 Kalah', 'Misi09Kalah', 'LatarMalam', 960, 540, array_merge([$title('KAMU KALAH', 280, 150, 420)], $button('TombolUlangi', 'ULANGI')), [
            E::comment('Layar kalah: ULANGI langsung memulai game kembali.'),
            E::block([E::onObjectClicked('TombolUlangi')], [E::goToLayout($fixed ? 'Misi 09 Game' : 'Misi 09')]),
        ], false);

        return [$start, $game, $win, $lose];
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function cannonMission(bool $fixed): array
    {
        $bullet = $this->inst('Peluru10', -200, -200, 24, 24);
        $bullet['behaviors'] = ['Bullet' => ['speed' => 600]];

        return $this->mission('Misi 10', 'Misi10', 'LatarLangit', 960, 540, [
            $this->inst('Meriam10', 120, 420, 150, 56),
            $bullet,
        ], [
            E::comment('Misi: meriam menghadap mouse; klik untuk menembakkan Peluru dari image point 1.'),
            E::block([E::onStart()], [E::destroy('Peluru10')]),
            E::block(
                [E::everyTick()],
                [E::angleToward('Meriam10', $fixed ? 'Mouse.X' : 'Mouse.Y', $fixed ? 'Mouse.Y' : 'Mouse.X')],
            ),
            E::block([E::onClick()], [E::spawn('Meriam10', 'Peluru10', 'Main', 1)]),
        ]);
    }

    // --- Pembantu ----------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $instances
     * @param  list<array<string, mixed>>  $events
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function mission(string $layout, string $sheet, string $background, int $width, int $height, array $instances, array $events, bool $withBrief = true, array $scenery = []): array
    {
        $brief = $withBrief ? $this->brief($layout) : null;
        $boxHeight = $withBrief ? $this->briefHeight((string) $brief, 940, 20) : 0;
        $main = $withBrief
            ? array_merge($instances, [['type' => 'PapanSoal', 'x' => 470, 'y' => -$boxHeight / 2 - 20, 'w' => 968, 'h' => $boxHeight + 28, 'collisions' => false], ['type' => 'Soal', 'x' => 0, 'y' => -$boxHeight - 20, 'w' => 940, 'h' => $boxHeight, 'text' => $brief, 'size' => 20, 'color' => [0, 0.85, 1, 1]]])
            : $instances;

        return [
            'layout' => [
                'name' => $layout,
                'width' => $width,
                'height' => $height,
                'sheet' => $sheet,
                'layers' => [
                    ['name' => 'Latar', 'color' => self::SKY[$background] ?? [0, 0, 0], 'instances' => array_merge([['type' => $background, 'x' => 0, 'y' => 0, 'w' => $width, 'h' => $height]], $scenery)],
                    ['name' => 'Main', 'transparent' => true, 'instances' => $main],
                ],
            ],
            'sheet' => E::sheet($sheet, $withBrief ? array_merge([E::comment($brief)], $events) : $events),
        ];
    }

    /**
     * Tinggi kotak teks soal menurut panjang teksnya: teks dipecah per kata seperti pembungkus baris Construct
     * (huruf tebal Arial kira-kira 0,67 x ukuran, jarak baris 1,55 x ukuran) supaya tidak ada baris yang terpotong.
     */
    private function briefHeight(string $text, int $width, int $size): int
    {
        $charWidth = $size * 0.67;
        $lines = 0;
        foreach (explode("\n", $text) as $paragraph) {
            $lines++;
            $used = 0.0;
            foreach (preg_split('/\s+/', trim($paragraph)) ?: [] as $word) {
                $wordWidth = mb_strlen($word) * $charWidth;
                $needed = $used === 0.0 ? $wordWidth : $used + $charWidth + $wordWidth;
                if ($used !== 0.0 && $needed > $width) {
                    $lines++;
                    $used = $wordWidth;
                } else {
                    $used = $needed;
                }
            }
        }

        return (int) ceil($lines * $size * 1.55) + 12;
    }

    /**
     * Teks soal yang ditaruh DI DALAM proyek: di atas bingkai layout (tidak ikut tampil saat game dijalankan)
     * dan sebagai komentar pertama event sheet.
     */
    private function brief(string $layout): string
    {
        $catalog = new ConstructMissions;
        $meta = $catalog->practice();
        $number = 0;
        $label = 'MISI';
        foreach ($catalog->all() as $mission) {
            if ($mission['layout'] === $layout) {
                $meta = $mission;
                $number = $mission['id'] + 1;
            }
        }
        foreach ($catalog->practiceSet() as $mission) {
            if ($mission['layout'] === $layout) {
                $meta = $mission;
                $number = $mission['id'] + 1;
                $label = 'LATIHAN';
            }
        }
        $heading = $number > 0 ? sprintf('SOAL %s %02d: %s', $label, $number, $meta['title']) : 'SOAL LATIHAN: '.$meta['title'];

        return implode('
', [$heading, $meta['goal'], 'EN: '.$meta['goalEn']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function inst(string $type, float $x, float $y, float $w, float $h): array
    {
        return ['type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    /**
     * @return array<string, mixed>
     */
    private function label(string $type, float $x, float $y, string $text): array
    {
        return ['type' => $type, 'x' => $x, 'y' => $y, 'w' => 260, 'h' => 36, 'text' => $text, 'size' => 24];
    }
}
