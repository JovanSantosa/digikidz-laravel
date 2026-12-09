<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Exceptions\ArenaException;
use App\Services\Arena\BundleFileTrack;
use App\Services\Arena\Roblox\Rbxl\RbxlReader;
use App\Services\Arena\Track;

/**
 * Track Roblox Studio: satu peta .rbxl berisi 10 rumah misi, dinilai sekaligus lewat mesin tiruan.
 */
final class RobloxTrack implements BundleFileTrack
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
        return $this->missions->count();
    }

    public function publicMissions(): array
    {
        return array_map($this->publicView(...), $this->missions->all());
    }

    public function practiceMission(): array
    {
        return $this->publicView($this->missions->practice());
    }

    public function starter(int $missionId): string
    {
        return $missionId === -1 ? $this->practiceStarter() : $this->bundleStarter();
    }

    public function bundleStarter(): string
    {
        return $this->map->competition('starter');
    }

    public function practiceStarter(): string
    {
        return $this->map->practice('starter');
    }

    public function solution(): string
    {
        return $this->map->competition('solution');
    }

    public function assess(string $bytes, int $missionId): array
    {
        if ($missionId === -1) {
            return $this->judge->judgePractice(RbxlReader::read($bytes));
        }

        return $this->assessBundle($bytes)[$missionId]
            ?? throw new ArenaException('Misi tidak ditemukan.', 404);
    }

    public function assessBundle(string $bytes): array
    {
        return $this->judge->judgeAll(RbxlReader::read($bytes));
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array<string, mixed>
     */
    private function publicView(array $mission): array
    {
        return array_intersect_key($mission, array_flip(['id', 'title', 'titleEn', 'topic', 'level', 'goal', 'goalEn', 'slug', 'hint']));
    }
}
