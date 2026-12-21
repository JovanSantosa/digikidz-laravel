<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Arena\BlockGrader;
use App\Services\Arena\Construct\ConstructMap;
use App\Services\Arena\PracticeMissionCatalog;
use App\Services\Arena\Roblox\LuauRunner;
use App\Services\Arena\Roblox\RobloxMap;
use App\Services\Arena\Roblox\RobloxMissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ArenaPracticeModeTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = ['x-arena-key' => 'test-admin-key'];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('arena.admin_key', 'test-admin-key');
        config()->set('arena.luau_binary', getenv('LUAU_BINARY') ?: 'luau');
        Storage::fake('local');
    }

    public function test_issue_tags_entries_with_the_session_mode_and_rejects_unknown_modes(): void
    {
        $this->issue('LAT01', 'scratch', 'latihan');
        $this->issue('LOM01', 'scratch');

        $list = $this->postJson('/api/arena', ['action' => 'list'], self::ADMIN)->assertOk();
        $modes = collect($list->json('entries'))->pluck('mode', 'code');
        $this->assertSame('latihan', $modes['LAT01']);
        $this->assertSame('lomba', $modes['LOM01']);
        $counts = collect($list->json('entries'))->pluck('missionCount', 'code');
        $this->assertSame(5, $counts['LAT01']);
        $this->assertSame(10, $counts['LOM01']);

        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Budi\tBAD01", 'minutes' => 30, 'mode' => 'ujian'], self::ADMIN)
            ->assertStatus(400)
            ->assertJsonPath('error', 'Jenis sesi tidak dikenal.');
    }

    public function test_scratch_practice_accepts_sb3_saved_from_the_full_editor(): void
    {
        $this->issue('LAT09', 'scratch', 'latihan');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT09'])->assertOk();
        $bytes = $this->emptySb3();

        $saved = $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_CONTENT_LENGTH' => (string) strlen($bytes),
            'HTTP_X_PARTICIPANT_CODE' => 'LAT09',
            'HTTP_X_MISSION' => '0',
            'HTTP_X_REVISION' => (string) $started->json('revision'),
        ], $bytes);

        $saved->assertOk()->assertJsonPath('answers.0.format', 'sb3');
        Storage::disk('local')->assertExists($saved->json('answers.0.key'));
    }

    public function test_scratch_practice_uses_five_simple_missions_with_their_own_answer_key(): void
    {
        $this->issue('LAT02', 'scratch', 'latihan');
        $opened = $this->postJson('/api/arena', ['action' => 'open', 'code' => 'LAT02'])->assertOk();
        $this->assertCount(5, $opened->json('practiceMissions'));
        $opened->assertJsonPath('practiceMissions.0.title', 'Geser Kanan');

        $grader = new BlockGrader(new PracticeMissionCatalog, PracticeMissionCatalog::FIXES);
        $state = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT02'])->assertOk();

        for ($id = 0; $id < 5; $id++) {
            if ($id !== PracticeMissionCatalog::COSTUME_MISSION) {
                $state = $this->postJson('/api/arena', ['action' => 'save', 'code' => 'LAT02', 'id' => $id, 'revision' => $state->json('revision'), 'program' => $grader->solution($id)])->assertOk();
            }
            if ($id < 4) {
                $state = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'LAT02', 'revision' => $state->json('revision')])->assertOk();
            }
        }

        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'LAT02', 'revision' => $state->json('revision')])->assertOk();
        $this->assertSame(4, $finished->json('score'));
        $this->assertSame([true, true, false, true, true], $finished->json('checks'));
    }

    public function test_scratch_practice_starter_blocks_do_not_pass(): void
    {
        $this->issue('LAT07', 'scratch', 'latihan');
        $state = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT07'])->assertOk();
        $missions = $state->json('practiceMissions');

        for ($id = 0; $id < 5; $id++) {
            if ($id !== PracticeMissionCatalog::COSTUME_MISSION) {
                $state = $this->postJson('/api/arena', ['action' => 'save', 'code' => 'LAT07', 'id' => $id, 'revision' => $state->json('revision'), 'program' => ['event' => $missions[$id]['event'], 'blocks' => $missions[$id]['blocks']]])->assertOk();
            }
            if ($id < 4) {
                $state = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'LAT07', 'revision' => $state->json('revision')])->assertOk();
            }
        }

        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'LAT07', 'revision' => $state->json('revision')])->assertOk();
        $this->assertSame(0, $finished->json('score'));
    }

    public function test_costume_practice_mission_is_a_real_costume_scenario_not_a_block_program(): void
    {
        $this->issue('LAT10', 'scratch', 'latihan');
        $state = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT10'])->assertOk();
        $state->assertJsonPath('practiceMissions.2.scenario', 'latihanKostum');

        $this->postJson('/api/arena', ['action' => 'save', 'code' => 'LAT10', 'id' => 0, 'revision' => $state->json('revision'), 'program' => ['event' => 'kanan', 'blocks' => []]])->assertOk();
        $state = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'LAT10', 'revision' => $state->json('revision') + 1])->assertOk();
        $state = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'LAT10', 'revision' => $state->json('revision')])->assertOk();

        $this->postJson('/api/arena', ['action' => 'save', 'code' => 'LAT10', 'id' => 2, 'revision' => $state->json('revision'), 'program' => ['event' => 'spasi', 'blocks' => []]])
            ->assertStatus(400);
    }

    public function test_scratch_practice_has_no_sixth_mission(): void
    {
        $this->issue('LAT03', 'scratch', 'latihan');
        $state = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT03'])->assertOk();

        $this->postJson('/api/arena', ['action' => 'save', 'code' => 'LAT03', 'id' => 5, 'revision' => $state->json('revision'), 'program' => ['event' => 'bendera', 'blocks' => []]])
            ->assertStatus(400);
    }

    public function test_construct_practice_is_a_three_mission_bundle(): void
    {
        $this->issue('LAT04', 'construct', 'latihan');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT04'])->assertOk();
        $started->assertJsonPath('trackInfo.bundle', true)->assertJsonPath('mode', 'latihan');
        $this->assertCount(3, $started->json('trackInfo.missions'));

        $starter = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'LAT04', 'id' => 0])->assertOk()->getContent();
        $wrong = $this->upload('LAT04', 0, $started->json('revision'), $starter)->assertOk();

        $right = $this->upload('LAT04', 0, $wrong->json('revision'), app(ConstructMap::class)->practiceSet('solution'))->assertOk();
        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'LAT04', 'revision' => $right->json('revision')])->assertOk();

        $this->assertSame([true, true, true], $finished->json('checks'));
        $this->assertSame(3, $finished->json('score'));
    }

    public function test_construct_practice_starter_fails_every_mission(): void
    {
        $this->issue('LAT05', 'construct', 'latihan');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT05'])->assertOk();
        $starter = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'LAT05', 'id' => 0])->assertOk()->getContent();

        $this->upload('LAT05', 0, $started->json('revision'), $starter)->assertOk();
        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'LAT05', 'revision' => $started->json('revision') + 1])->assertOk();

        $this->assertSame([false, false, false], $finished->json('checks'));
    }

    public function test_roblox_practice_is_a_three_house_bundle(): void
    {
        if (! app(LuauRunner::class)->available()) {
            $this->markTestSkipped('CLI Luau tidak tersedia. Pasang luau atau isi variabel lingkungan LUAU_BINARY.');
        }

        $this->issue('LAT06', 'roblox', 'latihan');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'LAT06'])->assertOk();
        $this->assertCount(3, $started->json('trackInfo.missions'));

        $starter = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'LAT06', 'id' => 0])->assertOk()->getContent();
        $wrong = $this->upload('LAT06', 0, $started->json('revision'), $starter)->assertOk();
        $right = $this->upload('LAT06', 0, $wrong->json('revision'), (new RobloxMap(new RobloxMissions))->practiceSet('solution'))->assertOk();
        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'LAT06', 'revision' => $right->json('revision')])->assertOk();

        $this->assertSame([true, true, true], $finished->json('checks'));
    }

    public function test_admin_downloads_the_practice_answer_key_separately_from_the_competition_one(): void
    {
        $practice = $this->postJson('/api/arena', ['action' => 'solution', 'track' => 'construct', 'mode' => 'latihan'], self::ADMIN)->assertOk();
        $competition = $this->postJson('/api/arena', ['action' => 'solution', 'track' => 'construct'], self::ADMIN)->assertOk();

        $this->assertNotSame($practice->getContent(), $competition->getContent());
        $this->assertStringStartsWith('PK', $practice->getContent());
    }

    private function issue(string $code, string $track, string $mode = 'lomba'): void
    {
        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Peserta\t{$code}", 'minutes' => 30, 'track' => $track, 'mode' => $mode], self::ADMIN)->assertOk();
    }

    private function upload(string $code, int $missionId, ?int $revision, string $bytes): TestResponse
    {
        $server = [
            'CONTENT_TYPE' => 'application/x.arena.file',
            'HTTP_CONTENT_LENGTH' => (string) strlen($bytes),
            'HTTP_X_PARTICIPANT_CODE' => $code,
            'HTTP_X_MISSION' => (string) $missionId,
        ];
        if ($revision !== null) {
            $server['HTTP_X_REVISION'] = (string) $revision;
        }

        return $this->call('POST', '/api/arena', [], [], [], $server, $bytes);
    }

    private function emptySb3(): string
    {
        $project = ['targets' => [[
            'isStage' => true, 'name' => 'Stage', 'variables' => [], 'lists' => [], 'broadcasts' => [],
            'blocks' => [], 'comments' => [], 'currentCostume' => 0, 'costumes' => [], 'sounds' => [],
            'volume' => 100, 'layerOrder' => 0,
        ], [
            'isStage' => false, 'name' => 'Sprite1', 'variables' => [], 'lists' => [], 'broadcasts' => [],
            'blocks' => [], 'comments' => [], 'currentCostume' => 0, 'costumes' => [], 'sounds' => [],
            'volume' => 100, 'layerOrder' => 1, 'visible' => true, 'x' => 0, 'y' => 0, 'size' => 100,
            'direction' => 90, 'draggable' => false, 'rotationStyle' => 'all around',
        ]], 'monitors' => [], 'extensions' => [], 'meta' => ['semver' => '3.0.0', 'vm' => '0.2.0', 'agent' => '']];
        $path = tempnam(sys_get_temp_dir(), 'sb3');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('project.json', json_encode($project));
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
