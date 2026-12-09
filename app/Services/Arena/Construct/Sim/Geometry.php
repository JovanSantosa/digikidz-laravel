<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Tabrakan antar kotak (boleh berputar) dengan metode sumbu pemisah.
 */
final class Geometry
{
    /** Tembus kurang dari ini dianggap hanya menempel. */
    private const TOUCH_EPSILON = 0.01;

    public static function overlaps(Instance $a, Instance $b): bool
    {
        [$al, $at, $ar, $ab] = $a->bounds();
        [$bl, $bt, $br, $bb] = $b->bounds();
        if ($ar - $bl <= self::TOUCH_EPSILON || $br - $al <= self::TOUCH_EPSILON || $ab - $bt <= self::TOUCH_EPSILON || $bb - $at <= self::TOUCH_EPSILON) {
            return false;
        }
        if (abs(fmod($a->angle, M_PI / 2)) < 1e-6 && abs(fmod($b->angle, M_PI / 2)) < 1e-6) {
            return true;
        }

        $pa = $a->corners();
        $pb = $b->corners();
        foreach ([$pa, $pb] as $poly) {
            for ($i = 0; $i < 2; $i++) {
                $dx = $poly[$i + 1][0] - $poly[$i][0];
                $dy = $poly[$i + 1][1] - $poly[$i][1];
                $len = hypot($dx, $dy);
                if ($len < 1e-9) {
                    continue;
                }
                $nx = -$dy / $len;
                $ny = $dx / $len;
                [$minA, $maxA] = self::project($pa, $nx, $ny);
                [$minB, $maxB] = self::project($pb, $nx, $ny);
                if ($maxA - $minB <= self::TOUCH_EPSILON || $maxB - $minA <= self::TOUCH_EPSILON) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function contains(Instance $i, float $px, float $py): bool
    {
        $c = cos(-$i->angle);
        $s = sin(-$i->angle);
        $dx = $px - $i->x;
        $dy = $py - $i->y;
        $lx = $dx * $c - $dy * $s + $i->originX * $i->width;
        $ly = $dx * $s + $dy * $c + $i->originY * $i->height;

        return $lx >= 0 && $lx <= $i->width && $ly >= 0 && $ly <= $i->height;
    }

    /**
     * @param  list<array{float, float}>  $poly
     * @return array{float, float}
     */
    private static function project(array $poly, float $nx, float $ny): array
    {
        $min = INF;
        $max = -INF;
        foreach ($poly as [$x, $y]) {
            $d = $x * $nx + $y * $ny;
            $min = min($min, $d);
            $max = max($max, $d);
        }

        return [$min, $max];
    }
}
