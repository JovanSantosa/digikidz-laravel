<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\BundleFileTrack;
use App\Services\Arena\Track;

/**
 * Sesi latihan Construct 3: satu proyek .c3p berisi tiga soal yang sangat sederhana.
 */
final class ConstructPracticeTrack implements BundleFileTrack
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
        return $this->judge->judgePracticeSet($this->project->read($bytes));
    }

    /**
     * @param  array<string, mixed>  $mission
     * @return array<string, mixed>
     */
    private function publicView(array $mission): array
    {
        return array_intersect_key($mission, array_flip(['id', 'title', 'titleEn', 'goal', 'goalEn', 'hint']));
    }
}
