<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Exceptions\ArenaException;
use App\Services\Arena\BundleFileTrack;
use App\Services\Arena\Roblox\Rbxl\RbxlReader;
use App\Services\Arena\Track;

/**
 * Sesi latihan Roblox Studio: satu peta .rbxl berisi tiga rumah latihan yang sangat sederhana.
 */
final class RobloxPracticeTrack implements BundleFileTrack
{
    public function __construct(
        private readonly RobloxMissions $missions,
        private readonly RobloxMap $map,
        private readonly RobloxJudge $judge,
    ) {}

    public function track(): Track
    {
        return Track::Roblox;
    }

    public function extension(): string
    {
        return 'rbxl';
    }

    public function missionCount(): int
    {
        return count($this->missions->practiceSet());
    }

    public function publicMissions(): array
    {
        return array_map($this->publicView(...), $this->missions->practiceSet());
    }

    public function practiceMission(): array
    {
        return $this->publicView($this->missions->practiceSet()[0]);
    }

    public function starter(int $missionId): string
    {
        return $this->bundleStarter();
    }

    public function bundleStarter(): string
    {
        return $this->map->practiceSet('starter');
    }

    public function practiceStarter(): string
    {
        return $this->bundleStarter();
    }

    public function solution(): string
    {
        return $this->map->practiceSet('solution');
    }

    public function assess(string $bytes, int $missionId): array
    {
        return $this->assessBundle($bytes)[max(0, $missionId)]
            ?? throw new ArenaException('Misi tidak ditemukan.', 404);
    }

    public function assessBundle(string $bytes): array
    {
        return $this->judge->judgePracticeSet(RbxlReader::read($bytes));
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array<string, mixed>
     */
    private function publicView(array $mission): array
    {
        return array_intersect_key($mission, array_flip(['id', 'title', 'titleEn', 'goal', 'goalEn', 'slug', 'hint']));
    }
}
