<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

/**
 * Petak tanah satu rumah misi. Koordinat lokal: dx sepanjang jalan, depan menjauhi jalan.
 */
final class RobloxPlot
{
    public const SIZE = 38.0;

    public function __construct(
        public readonly float $centerX,
        public readonly int $side,
    ) {}

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    public function pos(float $dx, float $dy, float $depth): array
    {
        return [$this->centerX + $dx, $dy, $this->side * (35.0 + $depth)];
    }

    /** Sisi papan yang menghadap jalan. */
    public function boardFace(): string
    {
        return $this->side > 0 ? 'Front' : 'Back';
    }
}
