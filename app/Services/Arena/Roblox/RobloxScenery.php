<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

/**
 * Hiasan peta: pohon, semak, bunga, lampu jalan, dan pagar. Semuanya terkunci dan tidak berskrip,
 * dan namanya berawalan "Hias" supaya tidak bertabrakan dengan objek misi.
 */
final class RobloxScenery
{
    private const FLOWERS = [[255, 110, 160], [255, 220, 70], [255, 255, 255], [190, 120, 255], [255, 140, 60]];

    /**
     * @param  array{0: float, 1: float, 2: float}  $at  titik di tanah
     * @return list<array<string, mixed>>
     */
    public static function tree(string $name, array $at, float $scale = 1.0, int $variant = 0): array
    {
        [$x, $y, $z] = $at;
        $leaf = [[70, 150, 75], [95, 175, 80], [55, 125, 85]][$variant % 3];
        $trunk = 5.0 * $scale;

        return [
            RobloxNodes::decor($name.'Batang', [$x, $y + $trunk / 2, $z], [1.4 * $scale, $trunk, 1.4 * $scale], [110, 75, 45], 'Wood'),
            RobloxNodes::ball($name.'Daun', [$x, $y + $trunk + 2.2 * $scale, $z], [7.0 * $scale, 6.5 * $scale, 7.0 * $scale], $leaf),
            RobloxNodes::ball($name.'DaunAtas', [$x + 0.6 * $scale, $y + $trunk + 4.6 * $scale, $z - 0.4 * $scale], [4.6 * $scale, 4.2 * $scale, 4.6 * $scale], [min(255, $leaf[0] + 18), min(255, $leaf[1] + 18), $leaf[2]]),
        ];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $at
     * @return array<string, mixed>
     */
    public static function bush(string $name, array $at, float $scale = 1.0): array
    {
        return RobloxNodes::ball($name, [$at[0], $at[1] + 1.1 * $scale, $at[2]], [3.6 * $scale, 2.6 * $scale, 3.2 * $scale], [64, 140, 70], 'SmoothPlastic', true);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $at
     * @return list<array<string, mixed>>
     */
    public static function flower(string $name, array $at, int $variant = 0): array
    {
        [$x, $y, $z] = $at;

        return [
            RobloxNodes::decor($name.'Tangkai', [$x, $y + 0.6, $z], [0.2, 1.2, 0.2], [60, 130, 60], 'SmoothPlastic', ['CanCollide' => false]),
            RobloxNodes::ball($name.'Bunga', [$x, $y + 1.4, $z], [0.95, 0.95, 0.95], self::FLOWERS[$variant % count(self::FLOWERS)]),
        ];
    }

    /**
     * Barisan bunga lurus di sepanjang sumbu x.
     *
     * @param  array{0: float, 1: float, 2: float}  $from
     * @return list<array<string, mixed>>
     */
    public static function flowerRow(string $name, array $from, int $count, float $gap, int $seed = 0): array
    {
        $nodes = [];
        for ($i = 0; $i < $count; $i++) {
            $nodes = [...$nodes, ...self::flower($name.($i + 1), [$from[0] + $i * $gap, $from[1], $from[2]], $seed + $i)];
        }

        return $nodes;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $at
     * @return list<array<string, mixed>>
     */
    public static function lamp(string $name, array $at, bool $light = true): array
    {
        [$x, $y, $z] = $at;
        $head = RobloxNodes::ball($name.'Kepala', [$x, $y + 8.6, $z], [2.0, 2.0, 2.0], [255, 233, 150], 'Neon');
        if ($light) {
            $head['children'][] = RobloxNodes::node('PointLight', 'Cahaya', ['Range' => 18.0, 'Brightness' => 1.2, 'Color' => [1.0, 0.92, 0.65]]);
        }

        return [
            RobloxNodes::decor($name.'Dasar', [$x, $y + 0.4, $z], [1.6, 0.8, 1.6], [70, 72, 85], 'Metal'),
            RobloxNodes::decor($name.'Tiang', [$x, $y + 4.0, $z], [0.6, 8.0, 0.6], [85, 88, 102], 'Metal'),
            $head,
        ];
    }

    /**
     * Pagar kayu dengan tiang sudut yang lebih tinggi.
     *
     * @return list<array<string, mixed>>
     */
    public static function fence(RobloxPlot $plot): array
    {
        $half = RobloxPlot::SIZE / 2;
        $rgb = [120, 85, 55];
        $nodes = [
            RobloxNodes::decor('PagarBelakang', $plot->pos(0, 1.4, $half), [RobloxPlot::SIZE, 2.2, 0.8], $rgb, 'WoodPlanks'),
            RobloxNodes::decor('PagarKiri', $plot->pos(-$half, 1.4, 0), [0.8, 2.2, RobloxPlot::SIZE], $rgb, 'WoodPlanks'),
            RobloxNodes::decor('PagarKanan', $plot->pos($half, 1.4, 0), [0.8, 2.2, RobloxPlot::SIZE], $rgb, 'WoodPlanks'),
        ];

        $post = [88, 60, 40];
        $n = 0;
        foreach ([-$half, -$half / 2, 0.0, $half / 2, $half] as $dx) {
            $nodes[] = RobloxNodes::decor('TiangPagarBelakang'.++$n, $plot->pos($dx, 2.0, $half), [1.2, 4.0, 1.2], $post, 'Wood');
        }
        foreach ([-$half, -$half / 2, 0.0, $half / 2] as $depth) {
            $nodes[] = RobloxNodes::decor('TiangPagarKiri'.++$n, $plot->pos(-$half, 2.0, $depth), [1.2, 4.0, 1.2], $post, 'Wood');
            $nodes[] = RobloxNodes::decor('TiangPagarKanan'.++$n, $plot->pos($half, 2.0, $depth), [1.2, 4.0, 1.2], $post, 'Wood');
        }

        return $nodes;
    }

    /**
     * Hiasan satu petak: pohon di sudut belakang, semak, dan bunga di tepi. Tidak menyentuh area objek misi (|dx| kurang dari 14)
     * maupun jalur masuk di dx = 14,5.
     *
     * @return list<array<string, mixed>>
     */
    public static function plot(RobloxPlot $plot, int $seed): array
    {
        $tree = fn (string $name, float $dx, float $depth, float $scale, int $v): array => self::tree($name, $plot->pos($dx, 0.2, $depth), $scale, $v);

        return [
            ...$tree('HiasPohonKiri', -15.5, 14.0, 1.2, $seed),
            ...$tree('HiasPohonKanan', 15.5, 12.0, 1.0, $seed + 1),
            ...$tree('HiasPohonKecil', -16.0, -4.0, 0.8, $seed + 2),
            self::bush('HiasSemakA', $plot->pos(16.0, 0.2, 1.0)),
            self::bush('HiasSemakB', $plot->pos(-16.0, 0.2, 5.0), 0.9),
            self::bush('HiasSemakC', $plot->pos(-16.0, 0.2, -9.0), 0.8),
            ...self::flowerRow('HiasBungaA', $plot->pos(-17.0, 0.2, 9.5), 1, 0, $seed + 1),
            ...self::flowerRow('HiasBungaB', $plot->pos(16.8, 0.2, 7.0), 1, 0, $seed + 2),
            ...self::flowerRow('HiasBungaC', $plot->pos(-14.5, 0.2, -13.5), 2, 1.4, $seed + 3),
            ...self::flowerRow('HiasBungaD', $plot->pos(13.8, 0.2, 16.5), 2, 1.4, $seed),
            RobloxNodes::decor('HiasBatuA', $plot->pos(15.0, 0.6, -6.5), [2.2, 1.4, 1.8], [140, 140, 150], 'Slate'),
            RobloxNodes::decor('HiasBatuB', $plot->pos(-15.0, 0.5, 1.0), [1.6, 1.0, 1.4], [125, 125, 135], 'Slate'),
        ];
    }
}
