<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\BundleFileTrack;
use App\Services\Arena\Track;

/**
 * Track Construct 3: satu proyek .c3p berisi 10 layout misi, dinilai sekaligus lewat mesin tiruan.
 */
final class ConstructTrack implements BundleFileTrack
{
    public function __construct(
        private readonly ConstructMissions $missions,
        private readonly ConstructMap $map,
        private readonly ConstructProject $project,
        private readonly ConstructJudge $judge,
    ) {}

    public function track(): Track
    {
        return Track::Construct;
    }

    public function extension(): string
    {
        return 'c3p';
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
            return $this->judge->judgePractice($this->project->read($bytes));
        }

        return $this->assessBundle($bytes)[$missionId]
            ?? throw new ArenaException('Misi tidak ditemukan.', 404);
    }

    public function assessBundle(string $bytes): array
    {
        return $this->judge->judgeAll($this->project->read($bytes));
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array<string, mixed>
     */
    private function publicView(array $mission): array
    {
        return array_intersect_key($mission, array_flip(['id', 'title', 'titleEn', 'topic', 'level', 'goal', 'goalEn', 'hint']));
    }
}
