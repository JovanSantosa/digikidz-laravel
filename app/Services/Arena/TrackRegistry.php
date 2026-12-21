<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Services\Arena\Construct\ConstructPracticeTrack;
use App\Services\Arena\Construct\ConstructTrack;
use App\Services\Arena\Roblox\RobloxPracticeTrack;
use App\Services\Arena\Roblox\RobloxTrack;

final class TrackRegistry
{
    public function __construct(
        private readonly ConstructTrack $construct,
        private readonly RobloxTrack $roblox,
        private readonly ConstructPracticeTrack $constructPractice,
        private readonly RobloxPracticeTrack $robloxPractice,
    ) {}

    /**
     * Track berbasis unggahan berkas, atau null untuk Scratch dan nilai yang tidak dikenal.
     */
    public function file(?string $track, ?string $mode = null): ?FileTrack
    {
        $practice = ArenaMode::fromEntry($mode) === ArenaMode::Practice;

        return match ($track) {
            Track::Construct->value => $practice ? $this->constructPractice : $this->construct,
            Track::Roblox->value => $practice ? $this->robloxPractice : $this->roblox,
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
