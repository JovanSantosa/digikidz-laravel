<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Services\Arena\Roblox\Rbxl\RbxlWriter;

/**
 * Membangun berkas peta .rbxl: area Start, jalan lurus, dan 10 rumah misi berpagar.
 */
final class RobloxMap
{
    public const FIRST_HOUSE_X = 60.0;

    public const HOUSE_SPACING = 50.0;

    public function __construct(private readonly RobloxMissions $missions) {}

    /**
     * @param  'starter'|'solution'  $variant
     */
    public function competition(string $variant): string
    {
        $fixed = $variant === 'solution';
        $houses = [];
        foreach ($this->missions->all() as $mission) {
            $id = (int) $mission['id'];
            $houses[] = $this->missions->house($id, $this->plotFor($id), $fixed);
        }

        return $this->write($houses, $this->missions->replicated());
    }

    /**
     * @param  'starter'|'solution'  $variant
     */
    public function practice(string $variant): string
    {
        $house = $this->missions->house(-1, new RobloxPlot(self::FIRST_HOUSE_X, 1), $variant === 'solution');

        return $this->write([$house], []);
    }

    /**
     * Peta sesi latihan: tiga rumah latihan.
     *
     * @param  'starter'|'solution'  $variant
     */
    public function practiceSet(string $variant): string
    {
        $houses = [];
        foreach ([0, 1, 2] as $index) {
            $houses[] = $this->missions->practiceHouse($index, $this->plotFor($index), $variant === 'solution');
        }

        return $this->write($houses, []);
    }

    private function plotFor(int $id): RobloxPlot
    {
        return new RobloxPlot(
            self::FIRST_HOUSE_X + intdiv($id, 2) * self::HOUSE_SPACING,
            $id % 2 === 0 ? 1 : -1,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $houses
     * @param  list<array<string, mixed>>  $replicated
     */
    private function write(array $houses, array $replicated): string
    {
        $workspace = RobloxNodes::node('Workspace', 'Workspace', [], [
            RobloxNodes::node('Terrain', 'Terrain'),
            $this->lobby(),
            ...$houses,
        ]);

        $roots = [
            $workspace,
            RobloxNodes::node('Players', 'Players'),
            RobloxNodes::node('Lighting', 'Lighting', ['ClockTime' => 14.0, 'Brightness' => 3.0, 'Ambient' => [0.55, 0.58, 0.68], 'OutdoorAmbient' => [0.62, 0.66, 0.76]]),
            RobloxNodes::node('ReplicatedStorage', 'ReplicatedStorage', [], $replicated),
            RobloxNodes::node('ServerScriptService', 'ServerScriptService', [], [$this->missions->leaderstats()]),
            RobloxNodes::node('ServerStorage', 'ServerStorage'),
            RobloxNodes::node('StarterGui', 'StarterGui'),
            RobloxNodes::node('StarterPack', 'StarterPack'),
            RobloxNodes::node('StarterPlayer', 'StarterPlayer'),
        ];

        return (new RbxlWriter)->write($roots);
    }

    /**
     * @return array<string, mixed>
     */
    private function lobby(): array
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_NOQUOTES);
        $welcome = '<font size="76" color="#FFD54A"><b>DIGIKIDZ DEBUG ARENA</b></font>'."\n"
            .'<font size="40" color="#7FE3FF"><b>Roblox Studio</b></font>'."\n\n"
            .'<b>Cara bermain</b>'."\n"
            .$e('1. Ikuti jalan ke kanan. Ada 10 rumah misi.')."\n"
            .$e('2. Baca papan di depan rumah. Papan itu memberi tahu apa yang harus diperbaiki.')."\n"
            .$e('3. Cari skripnya di jendela Explorer, perbaiki bug-nya, lalu tekan Ctrl + S.')."\n"
            .$e('4. Unggah berkas yang sama ke web lomba. Satu berkas menilai semua misi!')."\n\n"
            .'<font size="28" color="#C3C3E6"><b>English:</b> '.$e('Follow the road to the right to find 10 mission houses. Read the sign, find the bug in the Explorer, fix it, press Ctrl + S and upload the same file.').'</font>';

        $stone = [172, 166, 156];
        $nodes = [
            RobloxNodes::decor('Rumput', [150.0, -0.5, 0.0], [440.0, 1.0, 240.0], [84, 156, 78], 'Grass'),
            RobloxNodes::decor('Plaza', [-8.0, 0.15, 0.0], [52.0, 0.3, 56.0], $stone, 'Cobblestone'),
            RobloxNodes::decor('Jalan', [158.0, 0.1, 0.0], [296.0, 0.2, 16.0], [58, 61, 72], 'SmoothPlastic'),
            RobloxNodes::decor('TrotoarUtara', [158.0, 0.15, -9.6], [296.0, 0.3, 3.2], [196, 196, 202], 'Concrete'),
            RobloxNodes::decor('TrotoarSelatan', [158.0, 0.15, 9.6], [296.0, 0.3, 3.2], [196, 196, 202], 'Concrete'),
            RobloxNodes::part('SpawnLocation', [0.0, 0.8, 0.0], [8.0, 1.0, 8.0], [140, 80, 220], 'SmoothPlastic', ['Locked' => true], [], 'SpawnLocation'),
            RobloxNodes::panel('PapanSelamatDatang', [-6.0, 11.5, -27.0], [32.0, 21.0, 0.8], 'Back', $welcome, [26, 22, 64], [255, 255, 255], 36, 'Center', 'Center'),
            RobloxNodes::decor('TiangSelamatDatangKiri', [-18.0, 3.0, -27.0], [1.4, 6.0, 1.4], [90, 60, 40], 'Wood'),
            RobloxNodes::decor('TiangSelamatDatangKanan', [6.0, 3.0, -27.0], [1.4, 6.0, 1.4], [90, 60, 40], 'Wood'),
            RobloxNodes::decor('PitaSelamatDatang', [-6.0, 22.6, -27.0], [32.0, 2.0, 1.0], [112, 70, 210], 'SmoothPlastic'),
        ];

        foreach ($this->gate('Mulai', 18.0, 'MULAI  -  START', [112, 70, 210]) as $node) {
            $nodes[] = $node;
        }
        foreach ($this->gate('Selesai', 302.0, 'SELESAI! Simpan (Ctrl + S) lalu unggah', [70, 175, 95]) as $node) {
            $nodes[] = $node;
        }

        for ($i = 0; $i < 29; $i++) {
            $nodes[] = RobloxNodes::decor('GarisJalan'.($i + 1), [24.0 + $i * 10.0, 0.23, 0.0], [4.0, 0.06, 0.5], [245, 235, 160], 'SmoothPlastic', ['CanCollide' => false]);
        }

        $lampX = [35.0, 85.0, 135.0, 185.0, 235.0, 285.0];
        foreach ($lampX as $i => $x) {
            foreach ([-1, 1] as $side) {
                foreach (RobloxScenery::lamp('Lampu'.($i + 1).($side > 0 ? 'S' : 'U'), [$x, 0.3, $side * 11.6], true) as $node) {
                    $nodes[] = $node;
                }
            }
        }

        $row = 0;
        foreach ([-1, 1] as $side) {
            for ($x = 22.0; $x <= 300.0; $x += 26.0) {
                $row++;
                foreach (RobloxScenery::tree('HiasPohonTepi'.$row, [$x + ($side > 0 ? 6.0 : 0.0), 0.0, $side * 74.0], 1.5, $row) as $node) {
                    $nodes[] = $node;
                }
            }
        }
        foreach ([[-34.0, -22.0], [-34.0, 22.0], [-40.0, 0.0], [10.0, 40.0], [10.0, -40.0]] as $i => [$x, $z]) {
            foreach (RobloxScenery::tree('HiasPohonPlaza'.($i + 1), [$x, 0.0, $z], 1.3, $i) as $node) {
                $nodes[] = $node;
            }
        }
        foreach ([[-22.0, 14.0], [-22.0, -14.0], [4.0, 30.0], [4.0, -30.0]] as $i => [$x, $z]) {
            foreach (RobloxScenery::flowerRow('HiasBungaPlaza'.($i + 1), [$x, 0.3, $z], 6, 1.4, $i) as $node) {
                $nodes[] = $node;
            }
        }

        return RobloxNodes::node('Folder', 'Lobby', [], $nodes);
    }

    /**
     * Gerbang di atas jalan: dua tiang dan papan tulisan yang menghadap pemain yang datang dari kiri.
     *
     * @param  array{0: int, 1: int, 2: int}  $color
     * @return list<array<string, mixed>>
     */
    private function gate(string $name, float $x, string $text, array $color): array
    {
        return [
            RobloxNodes::decor('Gerbang'.$name.'TiangUtara', [$x, 7.0, -11.5], [2.0, 14.0, 2.0], $color, 'SmoothPlastic'),
            RobloxNodes::decor('Gerbang'.$name.'TiangSelatan', [$x, 7.0, 11.5], [2.0, 14.0, 2.0], $color, 'SmoothPlastic'),
            RobloxNodes::panel('Gerbang'.$name.'Papan', [$x, 14.8, 0.0], [2.4, 4.4, 27.0], 'Left', '<b>'.htmlspecialchars($text, ENT_NOQUOTES).'</b>', $color, [255, 255, 255], null, 'Center', 'Center'),
        ];
    }
}
