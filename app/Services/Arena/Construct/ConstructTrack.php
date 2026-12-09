<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\FileTrack;
use App\Services\Arena\Track;

final class ConstructTrack implements FileTrack
{
    public function __construct(
        private readonly ConstructMissions $missions,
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
        return count($this->missions->all());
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
        $mission = $this->requireMission($missionId);

        return $this->project->build($mission['starter'], 'DIGIKIDZ - '.$mission['title']);
    }

    public function assess(string $bytes, int $missionId): array
    {
        $mission = $this->requireMission($missionId);

        return $this->judge->assess($this->project->readEventSheets($bytes), $mission['scenarios']);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireMission(int $missionId): array
    {
        return $this->missions->find($missionId) ?? throw new ArenaException('Misi tidak ditemukan.', 404);
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array<string, mixed>
     */
    private function publicView(array $mission): array
    {
        return array_intersect_key($mission, array_flip(['id', 'title', 'titleEn', 'topic', 'level', 'goal', 'goalEn']));
    }
}
