<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Satu objek yang sedang hidup di layout: posisi, ukuran, sudut, variabel, dan perilakunya.
 */
final class Instance
{
    public bool $dead = false;

    public bool $visible = true;

    /** Sudut dalam radian searah jarum jam (seperti Construct). */
    public float $angle = 0.0;

    public float $opacity = 1.0;

    public string $text = '';

    public string $animation = '';

    public float $progress = 0.0;

    public float $maximum = 100.0;

    public bool $collisions = true;

    /** @var array<string, int|float|string> */
    public array $vars = [];

    /**
     * Perilaku menurut nama: id, enabled, props, dan state gerak.
     *
     * @var array<string, array{id: string, enabled: bool, props: array<string, mixed>, state: array<string, mixed>}>
     */
    public array $behaviors = [];

    public function __construct(
        public readonly int $uid,
        public readonly string $type,
        public readonly string $plugin,
        public string $layer,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public float $originX = 0.5,
        public float $originY = 0.5,
    ) {}

    public function degrees(): float
    {
        return rad2deg($this->angle);
    }

    /**
     * Sudut sebuah titik lokal (0..1 dari kiri-atas gambar) di koordinat layout.
     *
     * @return array{float, float}
     */
    public function toWorld(float $u, float $v): array
    {
        $lx = ($u - $this->originX) * $this->width;
        $ly = ($v - $this->originY) * $this->height;
        $c = cos($this->angle);
        $s = sin($this->angle);

        return [$this->x + $lx * $c - $ly * $s, $this->y + $lx * $s + $ly * $c];
    }

    /**
     * @return list<array{float, float}>
     */
    public function corners(): array
    {
        return [$this->toWorld(0, 0), $this->toWorld(1, 0), $this->toWorld(1, 1), $this->toWorld(0, 1)];
    }

    /**
     * Kotak pembatas sejajar sumbu: kiri, atas, kanan, bawah.
     *
     * @return array{float, float, float, float}
     */
    public function bounds(): array
    {
        $xs = [];
        $ys = [];
        foreach ($this->corners() as [$cx, $cy]) {
            $xs[] = $cx;
            $ys[] = $cy;
        }

        return [min($xs), min($ys), max($xs), max($ys)];
    }

    public function behavior(string $id): ?array
    {
        foreach ($this->behaviors as $behavior) {
            if (strcasecmp($behavior['id'], $id) === 0 && $behavior['enabled']) {
                return $behavior;
            }
        }

        return null;
    }

    public function hasBehavior(string $id): bool
    {
        return $this->behavior($id) !== null;
    }
}
