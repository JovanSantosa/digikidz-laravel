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
            'types' => array_intersect_key($this->types($fixed), array_flip(['Digi1', 'Koin1', 'Skor1', 'Soal', 'LatarRumput'])),
            'layouts' => [$mission['layout']],
            'sheets' => [$mission['sheet']],
            'firstLayout' => 'Latihan',
        ], 'DIGIKIDZ - Latihan Construct');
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

        return [
            'LatarRumput' => $tiled('rumput'),
            'LatarAspal' => $tiled('aspal'),
            'LatarMalam' => $tiled('malam'),
            'LatarLangit' => $tiled('langit'),
            'Soal' => $text,

            'Digi1' => $sprite('digi', [['EightDir', '8Direction']]),
            'Koin1' => $sprite('koin'),
            'Skor1' => $text,

            'Tobi2' => $sprite('tobi'),

            'Mobil3' => $sprite('mobil', [['Car', 'Car']]),

            'Mobil4' => $sprite('mobil', [['Car', 'Car']]),
            'TembokJalan' => $sprite('tembok', $fixed ? [['solid', 'Solid']] : []),

            'Bola5' => $sprite('bola', [['Bullet', 'Bullet']]),
            'TeksNyawa5' => $text,

            'Bola6' => $sprite('bola'),
            'Bumper6' => $sprite('kotak'),
            'Dinding6' => $sprite('dinding'),
            'TeksSkor6' => $text,

            'Digi7' => $sprite('digi', [['Platform', 'Platform']]),
            'Lantai7' => $sprite('lantai', [['solid', 'Solid']]),
            'Papan7' => $sprite('lantai', $fixed ? [['jumpthru', 'Jumpthru']] : []),

            'Digi8' => $sprite('digi', $fixed ? [['Platform', 'Platform'], ['scrollto', 'ScrollTo']] : [['Platform', 'Platform']]),
            'Lantai8' => $sprite('lantai', [['solid', 'Solid']]),

            'Meriam9' => $sprite('meriam', [], ['origin' => [0.15, 0.5], 'points' => [[0.97, 0.5]]]),
            'Peluru9' => $sprite('peluru', [['Bullet', 'Bullet']]),

            'Meriam10' => $sprite('meriam', [], ['origin' => [0.15, 0.5], 'points' => [[0.97, 0.5]]]),
            'Peluru10' => $sprite('peluru', [['Bullet', 'Bullet']]),
            'Sasaran10' => $sprite('jeno'),
            'TeksSkor10' => $text,
        ];
    }

    // --- Misi -------------------------------------------------------------------------------------

    /**
     * @return list<array{layout: array<string, mixed>, sheet: array<string, mixed>}>
     */
    private function missions(bool $fixed): array
    {
        return [
            $this->coinMission($fixed, 'Misi 01', 'Misi01'),
            $this->walkMission($fixed),
            $this->carMission($fixed),
            $this->wallMission($fixed),
            $this->ballMission($fixed),
            $this->bumperMission($fixed),
            $this->boardMission($fixed),
            $this->cameraMission($fixed),
            $this->cannonMission($fixed),
            $this->targetMission($fixed),
        ];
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
    private function walkMission(bool $fixed): array
    {
        $move = fn (int $key, string $id, string $axis, string $sign): array => E::block(
            [E::keyDown($key)],
            [E::action($id, 'Tobi2', [$axis => 'Tobi2.'.strtoupper($axis).' '.$sign.' 4'])],
        );

        return $this->mission('Misi 02', 'Misi02', 'LatarRumput', 960, 540, [$this->inst('Tobi2', 480, 270, 54, 72)], [
            E::comment('Misi: Tobi berjalan mengikuti tombol panah (4 piksel per tick).'),
            $move(E::KEY_RIGHT, 'set-x', 'x', '+'),
            $move(E::KEY_LEFT, 'set-x', 'x', $fixed ? '-' : '+'),
            $move(E::KEY_UP, 'set-y', 'y', $fixed ? '-' : '+'),
            $move(E::KEY_DOWN, 'set-y', 'y', '+'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function carMission(bool $fixed): array
    {
        $car = $this->inst('Mobil3', 160, 270, 96, 48);
        if (! $fixed) {
            $car['behaviors'] = ['Car' => ['default-controls' => false]];
        }

        return $this->mission('Misi 03', 'Misi03', 'LatarAspal', 960, 540, [$car], [
            E::comment('Misi: mobil bisa dikendarai dengan panah. Periksa properti perilaku Car.'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function wallMission(bool $fixed): array
    {
        return $this->mission('Misi 04', 'Misi04', 'LatarAspal', 960, 540, [
            $this->inst('Mobil4', 160, 270, 96, 48),
            $this->inst('TembokJalan', 640, 270, 40, 320),
        ], [
            E::comment('Misi: mobil harus berhenti di depan tembok. Periksa perilaku objek TembokJalan.'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function ballMission(bool $fixed): array
    {
        $ball = $this->inst('Bola5', 480, 60, 32, 32);
        $ball['angle'] = 90;
        $ball['behaviors'] = ['Bullet' => ['speed' => 150, 'gravity' => 500]];

        return $this->mission('Misi 05', 'Misi05', 'LatarMalam', 960, 540, [$ball, $this->label('TeksNyawa5', 16, 12, 'Nyawa: 3')], [
            E::comment('Misi: bola jatuh keluar layout, nyawa berkurang 1, bola kembali ke atas.'),
            E::variable('Nyawa', 3),
            E::block(
                [E::isOutsideLayout('Bola5')],
                [
                    $fixed ? E::subtract('Nyawa', 1) : E::add('Nyawa', 1),
                    E::action('set-position', 'Bola5', ['x' => '480', 'y' => '60']),
                    E::setText('TeksNyawa5', '"Nyawa: " & Nyawa'),
                ],
            ),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function bumperMission(bool $fixed): array
    {
        return $this->mission('Misi 06', 'Misi06', 'LatarMalam', 960, 540, [
            $this->inst('Bola6', 200, 100, 32, 32),
            $this->inst('Bumper6', 480, 270, 64, 64),
            $this->inst('Dinding6', 860, 270, 40, 200),
            $this->label('TeksSkor6', 16, 12, 'Skor: 0'),
        ], [
            E::comment('Misi: bola menabrak Bumper memberi 100 poin.'),
            E::variable('SkorBumper', 0),
            E::block(
                [E::onCollision('Bola6', $fixed ? 'Bumper6' : 'Dinding6')],
                [E::add('SkorBumper', 100), E::setText('TeksSkor6', '"Skor: " & SkorBumper')],
            ),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function boardMission(bool $fixed): array
    {
        return $this->mission('Misi 07', 'Misi07', 'LatarLangit', 960, 540, [
            $this->inst('Lantai7', 480, 528, 960, 24),
            $this->inst('Papan7', 480, 380, 200, 24),
            $this->inst('Digi7', 480, 325, 48, 78),
        ], [
            E::comment('Misi: Digi berdiri di atas Papan. Periksa perilaku objek Papan7.'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function cameraMission(bool $fixed): array
    {
        return $this->mission('Misi 08', 'Misi08', 'LatarLangit', 2400, 540, [
            $this->inst('Lantai8', 1200, 528, 2400, 24),
            $this->inst('Digi8', 100, 470, 48, 78),
        ], [
            E::comment('Misi: kamera mengikuti Digi. Periksa perilaku objek Digi8.'),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function cannonMission(bool $fixed): array
    {
        $bullet = $this->inst('Peluru9', -200, -200, 24, 24);
        $bullet['behaviors'] = ['Bullet' => ['speed' => 600]];

        return $this->mission('Misi 09', 'Misi09', 'LatarLangit', 960, 540, [
            $this->inst('Meriam9', 120, 420, 150, 56),
            $bullet,
        ], [
            E::comment('Misi: meriam menghadap mouse; klik untuk menembakkan Peluru dari image point 1.'),
            E::block([E::onStart()], [E::destroy('Peluru9')]),
            E::block(
                [E::everyTick()],
                [E::angleToward('Meriam9', $fixed ? 'Mouse.X' : 'Mouse.Y', $fixed ? 'Mouse.Y' : 'Mouse.X')],
            ),
            E::block([E::onClick()], [E::spawn('Meriam9', 'Peluru9', 'Main', 1)]),
        ]);
    }

    /**
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function targetMission(bool $fixed): array
    {
        $bullet = $this->inst('Peluru10', -200, -200, 24, 24);
        $bullet['behaviors'] = ['Bullet' => ['speed' => 600]];

        $events = [
            E::comment('Misi: peluru kena Sasaran, keduanya hilang dan skor bertambah. Peluru yang meleset juga harus dihapus.'),
            E::variable('SkorSasaran', 0),
            E::block([E::onStart()], [E::destroy('Peluru10')]),
            E::block([E::everyTick()], [E::angleToward('Meriam10', 'Mouse.X', 'Mouse.Y')]),
            E::block([E::onClick()], [E::spawn('Meriam10', 'Peluru10', 'Main', 1)]),
            E::block(
                [E::onCollision('Peluru10', 'Sasaran10')],
                array_merge(
                    [E::add('SkorSasaran', 1), E::destroy('Sasaran10')],
                    $fixed ? [E::destroy('Peluru10')] : [],
                    [E::setText('TeksSkor10', '"Skor: " & SkorSasaran')],
                ),
            ),
        ];
        if ($fixed) {
            $events[] = E::block([E::isOutsideLayout('Peluru10')], [E::destroy('Peluru10')]);
        } else {
            $events[] = E::comment('TODO: hapus Peluru yang keluar layout.');
        }

        return $this->mission('Misi 10', 'Misi10', 'LatarLangit', 960, 540, [
            $this->inst('Sasaran10', 740, 270, 70, 110),
            $this->inst('Meriam10', 120, 270, 150, 56),
            $bullet,
            $this->label('TeksSkor10', 16, 12, 'Skor: 0'),
        ], $events);
    }

    // --- Pembantu ----------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $instances
     * @param  list<array<string, mixed>>  $events
     * @return array{layout: array<string, mixed>, sheet: array<string, mixed>}
     */
    private function mission(string $layout, string $sheet, string $background, int $width, int $height, array $instances, array $events): array
    {
        $brief = $this->brief($layout);

        return [
            'layout' => [
                'name' => $layout,
                'width' => $width,
                'height' => $height,
                'sheet' => $sheet,
                'layers' => [
                    ['name' => 'Latar', 'instances' => [['type' => $background, 'x' => 0, 'y' => 0, 'w' => $width, 'h' => $height]]],
                    ['name' => 'Main', 'instances' => array_merge($instances, [['type' => 'Soal', 'x' => 0, 'y' => -380, 'w' => 940, 'h' => 360, 'text' => $brief, 'size' => 20]])],
                ],
            ],
            'sheet' => E::sheet($sheet, array_merge([E::comment($brief)], $events)),
        ];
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
        foreach ($catalog->all() as $mission) {
            if ($mission['layout'] === $layout) {
                $meta = $mission;
                $number = $mission['id'] + 1;
            }
        }
        $heading = $number > 0 ? sprintf('SOAL MISI %02d: %s', $number, $meta['title']) : 'SOAL LATIHAN: '.$meta['title'];

        return implode('
', [$heading, $meta['goal'], 'EN: '.$meta['goalEn'], 'Tingkat: '.$meta['level'].' | Topik: '.$meta['topic']]);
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
