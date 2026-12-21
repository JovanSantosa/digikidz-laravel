<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Arena\Vm\ScratchVmJudge;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ScratchVmJudgeTest extends TestCase
{
    /**
     * @return array<string, array{int|string}>
     */
    public static function scenarioMissions(): array
    {
        return [
            'koin' => [5],
            'hitung mundur' => [6],
            'ekspresi karakter' => [7],
            'berganti latar' => [8],
            'naik level' => [9],
            'latihan ganti kostum' => ['latihanKostum'],
        ];
    }

    #[DataProvider('scenarioMissions')]
    public function test_starter_project_fails_and_fixed_project_passes_in_the_real_scratch_vm(int|string $missionId): void
    {
        $judge = app(ScratchVmJudge::class);

        $this->assertFalse($judge->assess($missionId, $this->scenarioProject($missionId, false))['ok']);
        $this->assertTrue($judge->assess($missionId, $this->scenarioProject($missionId, true))['ok']);
    }

    public function test_failure_names_the_rule_that_was_broken(): void
    {
        $result = app(ScratchVmJudge::class)->assess(5, $this->scenarioProject(5, false));

        $this->assertSame('Skor harus bertambah 10 setiap karakter menyentuh koin.', $result['note']);
    }

    public function test_level_up_mission_fails_while_the_door_stays_closed(): void
    {
        $result = app(ScratchVmJudge::class)->assess(9, $this->scenarioProject(9, false));

        $this->assertSame('Setelah 5 berlian terkumpul, pintu harus terbuka (kostum Terbuka).', $result['note']);
    }

    /**
     * @return array<string, mixed>
     */
    private function scenarioProject(int|string $missionId, bool $fixed): array
    {
        $module = base_path('resources/js/lib/scenarios.mjs');
        $code = 'import {scenarioProject} from '.json_encode('file:///'.str_replace('\\', '/', $module)).';'
            .'const asset=f=>({assetId:"0123456789abcdef0123456789abcdef",ext:f.split(".").pop()});'
            .'process.stdout.write(JSON.stringify(scenarioProject('.json_encode($missionId).','.($fixed ? 'true' : 'false').',asset)));';
        $process = new Process(['node', '--input-type=module', '-e', $code]);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
}
