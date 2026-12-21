<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Arena\BlockGrader;
use App\Services\Arena\MissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

final class ArenaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('arena.admin_key', 'test-admin-key');
        Storage::fake('local');
    }

    public function test_home_page_renders_and_asset_redirect_works(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Debug Arena · DIGIKIDZ', false);

        $this->get('/static/assets/example.png')
            ->assertRedirect('https://cdn.jsdelivr.net/npm/@scratch/scratch-gui@15.4.0/dist/static/assets/example.png');

        $this->get('/static/assets/bad_file.exe')
            ->assertNotFound();
    }

    public function test_admin_auth_and_origin_validation(): void
    {
        $this->postJson('/api/arena', ['action' => 'list'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'Kunci panitia belum sesuai.');

        $this->postJson('/api/arena', ['action' => 'list'], [
            'Origin' => 'https://evil.example',
            'x-arena-key' => 'test-admin-key',
        ])->assertStatus(403)
            ->assertJsonPath('error', 'Asal permintaan tidak sesuai.');

        $this->postJson('/api/arena', ['action' => 'list'], [
            'x-arena-key' => 'test-admin-key',
        ])->assertOk()
            ->assertJsonPath('entries', []);
    }

    public function test_admin_can_delete_participants_and_their_files(): void
    {
        $headers = ['x-arena-key' => 'test-admin-key'];
        $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => 'Ani	DEL01
Budi	DEL02
Cici	DEL03',
            'minutes' => 30,
        ], $headers)->assertOk()->assertJsonPath('added', 3);

        Storage::disk('local')->put('projects/DEL01/0/a.sb3', 'x');
        Storage::disk('local')->put('projects/DEL02/bundle/b.c3p', 'y');
        Storage::disk('local')->put('projects/DEL03/0/c.sb3', 'z');

        $this->postJson('/api/arena', ['action' => 'delete', 'codes' => ['DEL01']])
            ->assertStatus(403);

        $this->postJson('/api/arena', ['action' => 'delete', 'codes' => []], $headers)->assertStatus(400);
        $this->postJson('/api/arena', ['action' => 'delete', 'codes' => 'DEL01'], $headers)->assertStatus(400);

        $response = $this->postJson('/api/arena', ['action' => 'delete', 'codes' => ['del01', ' DEL02 ', 'TIDAKADA']], $headers)
            ->assertOk()
            ->assertJsonPath('deleted', 2);

        $this->assertSame(['DEL03'], array_column($response->json('entries'), 'code'));
        Storage::disk('local')->assertMissing('projects/DEL01/0/a.sb3');
        Storage::disk('local')->assertMissing('projects/DEL02/bundle/b.c3p');
        Storage::disk('local')->assertExists('projects/DEL03/0/c.sb3');

        $this->postJson('/api/arena', ['action' => 'open', 'code' => 'DEL01'])->assertStatus(404);
    }

    public function test_full_competition_flow_with_program_and_sb3_upload(): void
    {
        // 1. Panitia mendaftarkan peserta
        $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => "Urian\tT1C01\nVania\tT1C02",
            'minutes' => 30,
        ], ['x-arena-key' => 'test-admin-key'])
            ->assertOk()
            ->assertJsonPath('added', 2);

        // Duplikat ditolak 409
        $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => "Dup\tt1c01",
            'minutes' => 30,
        ], ['x-arena-key' => 'test-admin-key'])
            ->assertStatus(409);

        // 2. Peserta open & start
        $this->postJson('/api/arena', ['action' => 'open', 'code' => 't1c01'])
            ->assertOk()
            ->assertJsonPath('code', 'T1C01')
            ->assertJsonPath('started', null);

        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'T1C01'])
            ->assertOk();
        $this->assertNotNull($started->json('started'));
        $revision = $started->json('revision');

        // 3. Simpan jawaban editor ringan untuk misi 0 (benar)
        $grader = new BlockGrader(new MissionCatalog);
        $savedProgram = $this->postJson('/api/arena', [
            'action' => 'save',
            'code' => 'T1C01',
            'id' => 0,
            'revision' => $revision,
            'program' => $grader->solution(0),
        ])->assertOk();
        $revision = $savedProgram->json('revision');
        $this->assertSame(1, $revision);

        // Konflik revision lama ditolak 409
        $this->postJson('/api/arena', [
            'action' => 'save',
            'code' => 'T1C01',
            'id' => 0,
            'revision' => 0,
            'program' => $grader->solution(0),
        ])->assertStatus(409);

        // Lanjut ke misi 1: misi 0 terkunci
        $advanced = $this->postJson('/api/arena', [
            'action' => 'advance',
            'code' => 'T1C01',
            'revision' => $revision,
        ])->assertOk()->assertJsonPath('currentMission', 1);
        $revision = $advanced->json('revision');

        // 4. Simpan binary .sb3 untuk misi 1 (benar)
        $sb3Bytes = $this->makeValidCoinSb3();
        $savedSb3 = $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_CONTENT_LENGTH' => (string) strlen($sb3Bytes),
            'HTTP_X_PARTICIPANT_CODE' => 'T1C01',
            'HTTP_X_MISSION' => '1',
            'HTTP_X_REVISION' => (string) $revision,
        ], $sb3Bytes);

        $savedSb3->assertOk();
        $revision = $savedSb3->json('revision');
        $storedKey = $savedSb3->json('answers.1.key');
        Storage::disk('local')->assertExists($storedKey);

        // Ambil proyek tersimpan via endpoint participant 'project' dan admin 'download'
        $this->postJson('/api/arena', ['action' => 'project', 'code' => 'T1C01', 'id' => 1])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/x.scratch.sb3');

        $this->postJson('/api/arena', ['action' => 'download', 'code' => 'T1C01', 'id' => 1], [
            'x-arena-key' => 'test-admin-key',
        ])->assertOk()
            ->assertHeader('Content-Type', 'application/x.scratch.sb3');

        // 5. Finish lomba -> skor = 2/10
        $finished = $this->postJson('/api/arena', [
            'action' => 'finish',
            'code' => 'T1C01',
            'revision' => $revision,
        ])->assertOk();
        $finished->assertJsonPath('score', 2)
            ->assertJsonPath('checks.0', true)
            ->assertJsonPath('checks.1', true)
            ->assertJsonPath('checks.2', false);

        // 6. Cek list panitia mengurutkan T1C01 (selesai) di atas T1C02 (belum mulai)
        $list = $this->postJson('/api/arena', ['action' => 'list'], ['x-arena-key' => 'test-admin-key'])
            ->assertOk();
        $list->assertJsonPath('entries.0.code', 'T1C01')
            ->assertJsonPath('entries.0.sb3Missions.0', 1)
            ->assertJsonPath('entries.1.code', 'T1C02');
    }

    public function test_binary_save_replaces_prior_sb3_file_and_rejects_non_integer_headers(): void
    {
        $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => "Siti\tBIN01",
            'minutes' => 30,
        ], ['x-arena-key' => 'test-admin-key'])->assertOk();

        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'BIN01'])->assertOk();
        $revision = $this->postJson('/api/arena', [
            'action' => 'advance',
            'code' => 'BIN01',
            'revision' => $started->json('revision'),
        ])->assertOk()->json('revision');
        $sb3Bytes = $this->makeValidCoinSb3();

        $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_CONTENT_LENGTH' => (string) strlen($sb3Bytes),
            'HTTP_X_PARTICIPANT_CODE' => 'BIN01',
            'HTTP_X_MISSION' => '1.5',
            'HTTP_X_REVISION' => (string) $revision,
        ], $sb3Bytes)->assertBadRequest();

        $first = $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_CONTENT_LENGTH' => (string) strlen($sb3Bytes),
            'HTTP_X_PARTICIPANT_CODE' => 'BIN01',
            'HTTP_X_MISSION' => '1',
            'HTTP_X_REVISION' => (string) $revision,
        ], $sb3Bytes)->assertOk();

        $firstKey = $first->json('answers.1.key');
        Storage::disk('local')->assertExists($firstKey);

        $second = $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_CONTENT_LENGTH' => (string) strlen($sb3Bytes),
            'HTTP_X_PARTICIPANT_CODE' => 'BIN01',
            'HTTP_X_MISSION' => '1',
            'HTTP_X_REVISION' => (string) $first->json('revision'),
        ], $sb3Bytes)->assertOk();

        $secondKey = $second->json('answers.1.key');
        $this->assertNotSame($firstKey, $secondKey);
        Storage::disk('local')->assertMissing($firstKey);
        Storage::disk('local')->assertExists($secondKey);
        $this->assertNull($second->json('score'));

        $finished = $this->postJson('/api/arena', [
            'action' => 'finish',
            'code' => 'BIN01',
            'revision' => $second->json('revision'),
        ])->assertOk();
        $this->assertSame(1, $finished->json('score'));
        $this->assertDatabaseHas('entries', ['code' => 'BIN01', 'score' => 1]);
    }

    public function test_scratch_missions_only_move_forward_and_entry_times_are_recorded(): void
    {
        $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => "Rani\tFWD01",
            'minutes' => 30,
        ], ['x-arena-key' => 'test-admin-key'])->assertOk();

        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'FWD01'])
            ->assertOk()
            ->assertJsonPath('currentMission', 0);
        $revision = $started->json('revision');
        $grader = new BlockGrader(new MissionCatalog);

        $this->postJson('/api/arena', [
            'action' => 'save',
            'code' => 'FWD01',
            'id' => 2,
            'revision' => $revision,
            'program' => $grader->solution(2),
        ])->assertStatus(409)->assertJsonPath('error', 'Misi ini belum dibuka. Selesaikan misi yang sedang aktif lebih dulu.');

        $advanced = $this->postJson('/api/arena', [
            'action' => 'advance',
            'code' => 'FWD01',
            'revision' => $revision,
        ])->assertOk()->assertJsonPath('currentMission', 1);
        $revision = $advanced->json('revision');

        $times = $advanced->json('missionTimes');
        $this->assertCount(10, $times);
        $this->assertSame($started->json('started'), $times[0]);
        $this->assertNotNull($times[1]);
        $this->assertGreaterThanOrEqual($times[0], $times[1]);
        $this->assertNull($times[2]);

        $this->postJson('/api/arena', [
            'action' => 'save',
            'code' => 'FWD01',
            'id' => 0,
            'revision' => $revision,
            'program' => $grader->solution(0),
        ])->assertStatus(409)->assertJsonPath('error', 'Misi ini sudah dilewati dan terkunci. Lanjutkan ke misi yang sedang aktif.');

        $this->postJson('/api/arena', [
            'action' => 'advance',
            'code' => 'FWD01',
            'revision' => 0,
        ])->assertStatus(409);

        $saved = $this->postJson('/api/arena', [
            'action' => 'save',
            'code' => 'FWD01',
            'id' => 1,
            'revision' => $revision,
            'program' => $grader->solution(1),
        ])->assertOk();
        $revision = $saved->json('revision');

        for ($mission = 2; $mission <= 9; $mission++) {
            $revision = $this->postJson('/api/arena', [
                'action' => 'advance',
                'code' => 'FWD01',
                'revision' => $revision,
            ])->assertOk()->assertJsonPath('currentMission', $mission)->json('revision');
        }

        $this->postJson('/api/arena', [
            'action' => 'advance',
            'code' => 'FWD01',
            'revision' => $revision,
        ])->assertStatus(400)->assertJsonPath('error', 'Ini misi terakhir. Kumpulkan jawabanmu untuk mengakhiri lomba.');

        $list = $this->postJson('/api/arena', ['action' => 'list'], ['x-arena-key' => 'test-admin-key'])->assertOk();
        $list->assertJsonPath('entries.0.currentMission', 9);
        $this->assertCount(10, $list->json('entries.0.missionTimes'));
        $this->assertNotContains(null, $list->json('entries.0.missionTimes'));
    }

    public function test_bulk_issue_over_200_participants_persists_all_entries(): void
    {
        $lines = [];
        for ($i = 1; $i <= 250; $i++) {
            $lines[] = "Peserta {$i}\tBULK{$i}";
        }

        $res = $this->postJson('/api/arena', [
            'action' => 'issue',
            'roster' => implode("\n", $lines),
            'minutes' => 45,
        ], ['x-arena-key' => 'test-admin-key'])->assertOk();

        $res->assertJsonPath('added', 250);
        $this->assertCount(250, $res->json('entries'));
        $this->assertDatabaseCount('entries', 250);
    }

    public function test_scenario_mission_is_graded_by_running_the_project_in_the_scratch_vm(): void
    {
        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Dewi\tVM001", 'minutes' => 30], ['x-arena-key' => 'test-admin-key'])->assertOk();
        $revision = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'VM001'])->json('revision');
        for ($i = 0; $i < 5; $i++) {
            $revision = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'VM001', 'revision' => $revision])
                ->assertOk()->json('revision');
        }

        $upload = fn (bool $fixed, int $rev) => $this->call('POST', '/api/arena', [], [], [], [
            'CONTENT_TYPE' => 'application/x.scratch.sb3',
            'HTTP_X_PARTICIPANT_CODE' => 'VM001',
            'HTTP_X_MISSION' => '5',
            'HTTP_X_REVISION' => (string) $rev,
        ], $this->scenarioSb3(5, $fixed));

        $starter = $upload(false, $revision)->assertOk();
        $this->assertDatabaseHas('entries', ['code' => 'VM001', 'score' => 0]);

        $solved = $upload(true, $starter->json('revision'))->assertOk();
        $solved->assertJsonPath('answers.5.format', 'sb3');
        $this->assertDatabaseHas('entries', ['code' => 'VM001', 'score' => 1]);
    }

    public function test_scenario_mission_rejects_block_program_saves(): void
    {
        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Dewi\tVM002", 'minutes' => 30], ['x-arena-key' => 'test-admin-key'])->assertOk();
        $revision = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'VM002'])->json('revision');
        for ($i = 0; $i < 5; $i++) {
            $revision = $this->postJson('/api/arena', ['action' => 'advance', 'code' => 'VM002', 'revision' => $revision])->json('revision');
        }

        $this->postJson('/api/arena', [
            'action' => 'save', 'code' => 'VM002', 'id' => 5, 'revision' => $revision,
            'program' => (new BlockGrader(new MissionCatalog))->solution(5),
        ])->assertStatus(400)->assertJsonPath('error', 'Misi ini dikerjakan di editor Scratch penuh.');
    }

    private function scenarioSb3(int $missionId, bool $fixed): string
    {
        $module = 'file:///'.str_replace('\\', '/', base_path('resources/js/lib/scenarios.mjs'));
        $code = 'import {scenarioProject} from '.json_encode($module).';'
            .'const asset=f=>({assetId:"0123456789abcdef0123456789abcdef",ext:f.split(".").pop()});'
            .'process.stdout.write(JSON.stringify(scenarioProject('.$missionId.','.($fixed ? 'true' : 'false').',asset)));';
        $process = new Process(['node', '--input-type=module', '-e', $code]);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        $tmp = tempnam(sys_get_temp_dir(), 'sb3');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('project.json', $process->getOutput());
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    private function makeValidCoinSb3(): string
    {
        $project = [
            'targets' => [
                [
                    'isStage' => true,
                    'variables' => [
                        'arena-score' => ['skor', 0],
                        'arena-energy' => ['energi', 3],
                    ],
                    'blocks' => [],
                ],
                [
                    'isStage' => false,
                    'variables' => [],
                    'x' => 0,
                    'y' => 0,
                    'size' => 100,
                    'direction' => 90,
                    'blocks' => [
                        'b1' => [
                            'opcode' => 'event_whenkeypressed',
                            'next' => 'b2',
                            'parent' => null,
                            'inputs' => [],
                            'fields' => ['KEY_OPTION' => ['space', null]],
                            'shadow' => false,
                            'topLevel' => true,
                        ],
                        'b2' => [
                            'opcode' => 'data_changevariableby',
                            'next' => null,
                            'parent' => 'b1',
                            'inputs' => ['VALUE' => [1, [4, '5']]],
                            'fields' => ['VARIABLE' => ['skor', 'arena-score']],
                            'shadow' => false,
                            'topLevel' => false,
                        ],
                    ],
                ],
            ],
        ];

        $tmp = tempnam(sys_get_temp_dir(), 'coin_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('project.json', json_encode($project));
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
