<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Perilaku bawaan Construct yang dipakai di materi: Solid, Jumpthru, Platform, Car, 8 Direction,
 * Bullet, dan Scroll To. Fisika (Physics) sengaja tidak disimulasikan.
 */
final class Behaviors
{
    private const DEFAULTS = [
        'platform' => ['max-speed' => 330, 'acceleration' => 1500, 'deceleration' => 1500, 'jump-strength' => 650, 'gravity' => 1500, 'max-fall-speed' => 1000, 'double-jump' => false, 'jump-sustain' => 0, 'default-controls' => true],
        'car' => ['max-speed' => 350, 'acceleration' => 200, 'deceleration' => 300, 'steer-speed' => 225, 'turn-while-stopped' => false, 'default-controls' => true],
        'eightdir' => ['max-speed' => 200, 'acceleration' => 600, 'deceleration' => 500, 'directions' => 'dir-8', 'default-controls' => true],
        'bullet' => ['speed' => 400, 'acceleration' => 0, 'gravity' => 0, 'bounce-off-solids' => false],
    ];

    private const LEFT = 37;

    private const UP = 38;

    private const RIGHT = 39;

    private const DOWN = 40;

    /**
     * @return array<string, mixed>
     */
    public static function defaults(string $id): array
    {
        return self::DEFAULTS[strtolower($id)] ?? [];
    }

    public static function step(Engine $engine, float $dt): void
    {
        foreach ($engine->alive() as $instance) {
            if ($instance->dead) {
                continue;
            }
            foreach ($instance->behaviors as $name => $behavior) {
                if (! $behavior['enabled']) {
                    continue;
                }
                match (strtolower($behavior['id'])) {
                    'platform' => self::platform($engine, $instance, $name, $dt),
                    'car' => self::car($engine, $instance, $name, $dt),
                    'eightdir' => self::eightDirection($engine, $instance, $name, $dt),
                    'bullet' => self::bullet($engine, $instance, $name, $dt),
                    default => null,
                };
            }
        }
        $engine->clearSimulatedControls();
        self::scrollTo($engine);
    }

    private static function prop(Instance $i, string $name, string $key): float
    {
        return Expression::number($i->behaviors[$name]['props'][$key] ?? 0);
    }

    private static function flag(Instance $i, string $name, string $key): bool
    {
        return (bool) ($i->behaviors[$name]['props'][$key] ?? false);
    }

    private static function control(Engine $engine, Instance $i, string $name, string $control, int $key): bool
    {
        if ($engine->simulated($i->uid, $control)) {
            return true;
        }

        return self::flag($i, $name, 'default-controls') && $engine->keyDown($key);
    }

    private static function platform(Engine $engine, Instance $i, string $name, float $dt): void
    {
        $max = self::prop($i, $name, 'max-speed');
        $accel = self::prop($i, $name, 'acceleration');
        $decel = self::prop($i, $name, 'deceleration');
        $gravity = self::prop($i, $name, 'gravity');
        $fall = self::prop($i, $name, 'max-fall-speed');
        $state = &$i->behaviors[$name]['state'];
        $vx = (float) ($state['vx'] ?? 0);
        $vy = (float) ($state['vy'] ?? 0);

        $left = self::control($engine, $i, $name, 'left', self::LEFT);
        $right = self::control($engine, $i, $name, 'right', self::RIGHT);
        $jump = $engine->simulated($i->uid, 'jump') || (self::flag($i, $name, 'default-controls') && $engine->keyJustPressed(self::UP));
        $dir = ($right ? 1 : 0) - ($left ? 1 : 0);

        if ($dir !== 0) {
            $turning = $vx * $dir < 0;
            $vx += $dir * ($accel + ($turning ? $decel : 0)) * $dt;
            $vx = max(-$max, min($max, $vx));
        } else {
            $step = $decel * $dt;
            $vx = abs($vx) <= $step ? 0.0 : $vx - $step * ($vx <=> 0);
        }

        $onFloor = self::standing($engine, $i);
        if ($jump && $onFloor) {
            $vy = -self::prop($i, $name, 'jump-strength');
            $onFloor = false;
        }
        $vy = min($fall, $vy + $gravity * $dt);

        $moved = self::moveBy($engine, $i, $vx * $dt, 0.0, false);
        if ($moved['blockedX']) {
            $vx = 0.0;
        }
        $moved = self::moveBy($engine, $i, 0.0, $vy * $dt, true);
        if ($moved['blockedY']) {
            $vy = 0.0;
        }

        $state['vx'] = $vx;
        $state['vy'] = $vy;
        $state['floor'] = self::standing($engine, $i);
    }

    private static function standing(Engine $engine, Instance $i): bool
    {
        $i->y += 1.0;
        $hit = self::blockedAt($engine, $i, true, $i->bounds()[3] - 1.0);
        $i->y -= 1.0;

        return $hit;
    }

    private static function car(Engine $engine, Instance $i, string $name, float $dt): void
    {
        $max = self::prop($i, $name, 'max-speed');
        $accel = self::prop($i, $name, 'acceleration');
        $decel = self::prop($i, $name, 'deceleration');
        $steer = self::prop($i, $name, 'steer-speed');
        $state = &$i->behaviors[$name]['state'];
        $speed = (float) ($state['speed'] ?? 0);

        $up = self::control($engine, $i, $name, 'up', self::UP);
        $down = self::control($engine, $i, $name, 'down', self::DOWN);
        $left = self::control($engine, $i, $name, 'left', self::LEFT);
        $right = self::control($engine, $i, $name, 'right', self::RIGHT);

        if ($up && ! $down) {
            $speed = min($max, $speed + ($speed < 0 ? $accel + $decel : $accel) * $dt);
        } elseif ($down && ! $up) {
            $speed = max(-$max / 2, $speed - ($speed > 0 ? $accel + $decel : $accel) * $dt);
        } else {
            $step = $decel * $dt;
            $speed = abs($speed) <= $step ? 0.0 : $speed - $step * ($speed <=> 0);
        }

        $turn = ($right ? 1 : 0) - ($left ? 1 : 0);
        if ($turn !== 0 && (abs($speed) > 1 || self::flag($i, $name, 'turn-while-stopped'))) {
            $factor = self::flag($i, $name, 'turn-while-stopped') ? 1.0 : min(1.0, abs($speed) / max(1.0, $max * 0.25));
            $i->angle += deg2rad($steer * $dt * $turn * $factor) * ($speed < 0 ? -1 : 1);
        }

        $moved = self::moveBy($engine, $i, cos($i->angle) * $speed * $dt, sin($i->angle) * $speed * $dt, false);
        if ($moved['blockedX'] || $moved['blockedY']) {
            $speed = 0.0;
        }
        $state['speed'] = $speed;
    }

    private static function eightDirection(Engine $engine, Instance $i, string $name, float $dt): void
    {
        $max = self::prop($i, $name, 'max-speed');
        $accel = self::prop($i, $name, 'acceleration');
        $decel = self::prop($i, $name, 'deceleration');
        $state = &$i->behaviors[$name]['state'];
        $vx = (float) ($state['vx'] ?? 0);
        $vy = (float) ($state['vy'] ?? 0);

        $dx = (self::control($engine, $i, $name, 'right', self::RIGHT) ? 1 : 0) - (self::control($engine, $i, $name, 'left', self::LEFT) ? 1 : 0);
        $dy = (self::control($engine, $i, $name, 'down', self::DOWN) ? 1 : 0) - (self::control($engine, $i, $name, 'up', self::UP) ? 1 : 0);

        $axis = static function (float $v, int $dir) use ($accel, $decel, $max, $dt): float {
            if ($dir !== 0) {
                return max(-$max, min($max, $v + $dir * $accel * $dt));
            }
            $step = $decel * $dt;

            return abs($v) <= $step ? 0.0 : $v - $step * ($v <=> 0);
        };
        $vx = $axis($vx, $dx);
        $vy = $axis($vy, $dy);
        $speed = hypot($vx, $vy);
        if ($speed > $max) {
            $vx *= $max / $speed;
            $vy *= $max / $speed;
        }

        $moved = self::moveBy($engine, $i, $vx * $dt, $vy * $dt, false);
        if ($moved['blockedX']) {
            $vx = 0.0;
        }
        if ($moved['blockedY']) {
            $vy = 0.0;
        }
        $state['vx'] = $vx;
        $state['vy'] = $vy;
    }

    private static function bullet(Engine $engine, Instance $i, string $name, float $dt): void
    {
        $state = &$i->behaviors[$name]['state'];
        if (! isset($state['speed'])) {
            $state['speed'] = self::prop($i, $name, 'speed');
            $state['vx'] = cos($i->angle) * $state['speed'];
            $state['vy'] = sin($i->angle) * $state['speed'];
        }
        $accel = self::prop($i, $name, 'acceleration');
        $gravity = self::prop($i, $name, 'gravity');
        $state['vx'] += cos($i->angle) * $accel * $dt;
        $state['vy'] += sin($i->angle) * $accel * $dt + $gravity * $dt;

        $i->x += $state['vx'] * $dt;
        $i->y += $state['vy'] * $dt;

        if (self::flag($i, $name, 'bounce-off-solids') && self::blockedAt($engine, $i, false, 0.0)) {
            $i->x -= $state['vx'] * $dt;
            $i->y -= $state['vy'] * $dt;
            $state['vx'] = -$state['vx'];
            $state['vy'] = -$state['vy'];
            $i->angle = atan2($state['vy'], $state['vx']);
        }
    }

    private static function scrollTo(Engine $engine): void
    {
        $targets = [];
        foreach ($engine->alive() as $i) {
            if (! $i->dead && $i->hasBehavior('scrollto')) {
                $targets[] = $i;
            }
        }
        if ($targets === []) {
            return;
        }
        $x = array_sum(array_map(static fn (Instance $i): float => $i->x, $targets)) / count($targets);
        $y = array_sum(array_map(static fn (Instance $i): float => $i->y, $targets)) / count($targets);
        $engine->scrollTo($x, $y);
    }

    /**
     * Menggeser objek per langkah kecil sampai menabrak Solid (atau Jumpthru dari atas).
     *
     * @return array{blockedX: bool, blockedY: bool}
     */
    private static function moveBy(Engine $engine, Instance $i, float $dx, float $dy, bool $vertical): array
    {
        $blockedX = false;
        $blockedY = false;

        $axis = static function (float $delta, bool $isY) use ($engine, $i, $vertical): bool {
            if (abs($delta) < 1e-9) {
                return false;
            }
            $steps = max(1, (int) ceil(abs($delta) / 2.0));
            $each = $delta / $steps;
            for ($s = 0; $s < $steps; $s++) {
                $before = $isY ? $i->y : $i->x;
                $bottomBefore = $i->bounds()[3];
                if ($isY) {
                    $i->y += $each;
                } else {
                    $i->x += $each;
                }
                $hit = self::blockedAt($engine, $i, $isY && $each > 0 && $vertical, $bottomBefore);
                if ($hit) {
                    $lo = 0.0;
                    $hi = $each;
                    for ($b = 0; $b < 12; $b++) {
                        $mid = ($lo + $hi) / 2;
                        if ($isY) {
                            $i->y = $before + $mid;
                        } else {
                            $i->x = $before + $mid;
                        }
                        if (self::blockedAt($engine, $i, $isY && $each > 0 && $vertical, $bottomBefore)) {
                            $hi = $mid;
                        } else {
                            $lo = $mid;
                        }
                    }
                    if ($isY) {
                        $i->y = $before + $lo;
                    } else {
                        $i->x = $before + $lo;
                    }

                    return true;
                }
            }

            return false;
        };

        $blockedX = $axis($dx, false);
        $blockedY = $axis($dy, true);

        return ['blockedX' => $blockedX, 'blockedY' => $blockedY];
    }

    /**
     * Apakah objek ini sekarang menembus Solid, atau Jumpthru yang baru saja ia lewati dari atas.
     */
    private static function blockedAt(Engine $engine, Instance $i, bool $checkJumpthru, float $bottomBefore): bool
    {
        if (! $i->collisions) {
            return false;
        }
        foreach ($engine->alive() as $other) {
            if ($other === $i || $other->dead || ! $other->collisions) {
                continue;
            }
            if ($other->hasBehavior('solid') && Geometry::overlaps($i, $other)) {
                return true;
            }
            if ($checkJumpthru && $other->hasBehavior('jumpthru') && $bottomBefore <= $other->bounds()[1] + 1.0 && Geometry::overlaps($i, $other)) {
                return true;
            }
        }

        return false;
    }
}
