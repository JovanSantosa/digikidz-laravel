<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Services\Arena\Construct\ConstructTrack;
use App\Services\Arena\Roblox\RobloxTrack;

final class TrackRegistry
{
    public function __construct(
        private readonly ConstructTrack $construct,
        private readonly RobloxTrack $roblox,
    ) {}

    /**
     * Track berbasis unggahan berkas, atau null untuk Scratch dan nilai yang tidak dikenal.
     */
    public function file(?string $track): ?FileTrack
    {
        return match ($track) {
            Track::Construct->value => $this->construct,
            Track::Roblox->value => $this->roblox,
            default => null,
        };
    }

    /**
     * @return list<FileTrack>
     */
    public function fileTracks(): array
    {
        return [$this->construct, $this->roblox];
    }
}
