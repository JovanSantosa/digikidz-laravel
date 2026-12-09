<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Arena\Construct\ConstructMap;
use App\Services\Arena\Roblox\LuauRunner;
use App\Services\Arena\Roblox\RobloxMap;
use App\Services\Arena\Roblox\RobloxMissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ArenaFileTrackApiTest extends TestCase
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

    public function test_issue_stores_the_track_and_rejects_unknown_tracks(): void
    {
        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Ani\tCON01", 'minutes' => 30, 'track' => 'construct'], self::ADMIN)
            ->assertOk()
            ->assertJsonPath('entries.0.track', 'construct')
            ->assertJsonPath('entries.0.missionCount', 10)
            ->assertJsonPath('tracks.construct.extension', 'c3p');

        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Budi\tSCR01", 'minutes' => 30], self::ADMIN)
            ->assertOk()
            ->assertJsonPath('entries.1.track', 'scratch');

        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Cici\tBAD01", 'minutes' => 30, 'track' => 'unity'], self::ADMIN)
            ->assertStatus(400)
            ->assertJsonPath('error', 'Track lomba tidak dikenal.');
    }

    public function test_construct_participant_flow_scores_uploads_automatically(): void
    {
        $this->issue('CON01', 'construct');
        $opened = $this->postJson('/api/arena', ['action' => 'open', 'code' => 'CON01'])->assertOk();
        $opened->assertJsonPath('track', 'construct');

        // Latihan boleh diunduh dan dinilai sebelum lomba dimulai, tanpa disimpan.
        $practiceStarter = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'CON01', 'id' => -1])->assertOk();
        $this->assertStringStartsWith('PK', $practiceStarter->getContent());
        $this->upload('CON01', -1, null, app(ConstructMap::class)->practice('solution'))->assertOk()->assertJsonPath('ok', true);
        $this->upload('CON01', -1, null, $practiceStarter->getContent())->assertOk()->assertJsonPath('ok', false);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Misi lomba terkunci sampai peserta menekan mulai.
        $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'CON01', 'id' => 0])
            ->assertStatus(400)
            ->assertJsonPath('error', 'Mulai lomba terlebih dahulu.');

        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'CON01'])->assertOk();
        $started->assertJsonPath('trackInfo.extension', 'c3p');
        $started->assertJsonPath('trackInfo.bundle', true);
        $this->assertCount(10, $started->json('trackInfo.missions'));
        $this->assertArrayNotHasKey('solution', $started->json('trackInfo.missions.0'));

        $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'CON01', 'id' => 0])->assertOk();

        $wrong = $this->upload('CON01', 0, $started->json('revision'), $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'CON01', 'id' => 0])->getContent())->assertOk();
        $firstKey = $wrong->json('answers.0.key');
        Storage::disk('local')->assertExists($firstKey);

        $right = $this->upload('CON01', 0, $wrong->json('revision'), $this->solutionBytes())->assertOk();
        $secondKey = $right->json('answers.0.key');
        $this->assertNotSame($firstKey, $secondKey);
        Storage::disk('local')->assertMissing($firstKey);
        Storage::disk('local')->assertExists($secondKey);
        $this->assertNull($right->json('score'));

        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'CON01', 'revision' => $right->json('revision')])->assertOk();
        $this->assertSame(10, $finished->json('score'));
        $this->assertSame(array_fill(0, 10, true), $finished->json('checks'));
        $this->assertDatabaseHas('entries', ['code' => 'CON01', 'score' => 10, 'track' => 'construct']);
    }

    public function test_upload_validates_mission_revision_and_file_content(): void
    {
        $this->issue('CON02', 'construct');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'CON02'])->assertOk();
        $revision = $started->json('revision');

        $this->upload('CON02', 12, $revision, $this->solutionBytes())->assertStatus(400)->assertJsonPath('error', 'Misi tidak valid.');
        $this->upload('CON02', 0, null, $this->solutionBytes())->assertStatus(409);
        $this->upload('CON02', 0, $revision, 'bukan zip')->assertStatus(400)->assertJsonPath('error', 'Berkas .c3p tidak valid. Pastikan kamu menyimpannya sebagai proyek tunggal (.c3p).');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_after_finish_is_ignored(): void
    {
        $this->issue('CON03', 'construct');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'CON03'])->assertOk();
        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'CON03', 'revision' => $started->json('revision')])->assertOk();

        $late = $this->upload('CON03', 0, $finished->json('revision'), $this->solutionBytes())->assertOk();

        $this->assertSame(0, $late->json('score'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_scratch_and_file_tracks_cannot_use_each_others_endpoints(): void
    {
        $this->issue('CON04', 'construct');
        $this->issue('SCR04', 'scratch');
        $conRevision = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'CON04'])->json('revision');
        $scrRevision = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'SCR04'])->json('revision');

        $this->postJson('/api/arena', ['action' => 'save', 'code' => 'CON04', 'id' => 0, 'revision' => $conRevision, 'program' => []])
            ->assertStatus(409)
            ->assertJsonPath('error', 'Peserta ini mengikuti track lomba lain.');

        $this->upload('SCR04', 0, $scrRevision, $this->solutionBytes())
            ->assertStatus(409)
            ->assertJsonPath('error', 'Peserta ini tidak mengikuti track unggah berkas.');
        $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'SCR04', 'id' => -1])->assertStatus(409);
    }

    public function test_storage_starter_overrides_the_generated_one(): void
    {
        $this->issue('CON05', 'construct');
        Storage::disk('local')->put('starters/construct/practice.c3p', 'PK-berkas-panitia');

        $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'CON05', 'id' => -1])
            ->assertOk()
            ->assertSee('PK-berkas-panitia', false);
    }

    public function test_admin_lists_and_downloads_uploaded_files_for_the_track(): void
    {
        $this->issue('CON06', 'construct');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'CON06'])->assertOk();
        $bytes = $this->solutionBytes();
        $this->upload('CON06', 0, $started->json('revision'), $bytes)->assertOk();

        $this->postJson('/api/arena', ['action' => 'list'], self::ADMIN)
            ->assertOk()
            ->assertJsonPath('entries.0.uploadMissions', [0]);

        $download = $this->postJson('/api/arena', ['action' => 'download', 'code' => 'CON06', 'id' => 0], self::ADMIN)->assertOk();
        $this->assertSame($bytes, $download->getContent());
        $this->assertStringContainsString('application/octet-stream', (string) $download->headers->get('Content-Type'));
    }

    public function test_roblox_single_map_upload_grades_all_ten_missions(): void
    {
        if (! app(LuauRunner::class)->available()) {
            $this->markTestSkipped('CLI Luau tidak tersedia. Pasang luau atau isi variabel lingkungan LUAU_BINARY.');
        }

        $map = new RobloxMap(new RobloxMissions);
        $this->issue('ROB01', 'roblox');

        $practice = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'ROB01', 'id' => -1])->assertOk();
        $this->assertStringStartsWith('<roblox!', $practice->getContent());
        $this->upload('ROB01', -1, null, $practice->getContent())->assertOk()->assertJsonPath('ok', false);
        $this->upload('ROB01', -1, null, $map->practice('solution'))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'ROB01'])->assertOk();
        $started->assertJsonPath('trackInfo.extension', 'rbxl')->assertJsonPath('trackInfo.bundle', true);
        $this->assertCount(10, $started->json('trackInfo.missions'));

        $starter = $this->postJson('/api/arena', ['action' => 'starter', 'code' => 'ROB01', 'id' => 0])->assertOk()->getContent();
        $wrong = $this->upload('ROB01', 0, $started->json('revision'), $starter)->assertOk();
        $firstKey = $wrong->json('answers.0.key');
        Storage::disk('local')->assertExists($firstKey);

        $right = $this->upload('ROB01', 0, $wrong->json('revision'), $map->competition('solution'))->assertOk();
        Storage::disk('local')->assertMissing($firstKey);
        Storage::disk('local')->assertExists($right->json('answers.0.key'));

        $finished = $this->postJson('/api/arena', ['action' => 'finish', 'code' => 'ROB01', 'revision' => $right->json('revision')])->assertOk();
        $this->assertSame(10, $finished->json('score'));
        $this->assertSame(array_fill(0, 10, true), $finished->json('checks'));

        $this->postJson('/api/arena', ['action' => 'solution', 'track' => 'roblox'], self::ADMIN)->assertOk();
        $this->postJson('/api/arena', ['action' => 'download', 'code' => 'ROB01', 'id' => 0], self::ADMIN)->assertOk();
    }

    public function test_roblox_invalid_upload_does_not_replace_a_valid_one(): void
    {
        if (! app(LuauRunner::class)->available()) {
            $this->markTestSkipped('CLI Luau tidak tersedia.');
        }

        $this->issue('ROB02', 'roblox');
        $started = $this->postJson('/api/arena', ['action' => 'start', 'code' => 'ROB02'])->assertOk();
        $good = $this->upload('ROB02', 0, $started->json('revision'), (new RobloxMap(new RobloxMissions))->competition('solution'))->assertOk();

        $this->upload('ROB02', 0, $good->json('revision'), 'bukan rbxl')->assertStatus(400);
        $this->upload('ROB02', 0, $good->json('revision'), '<roblox xmlns="x"></roblox>')->assertStatus(400);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    private function issue(string $code, string $track): void
    {
        $this->postJson('/api/arena', ['action' => 'issue', 'roster' => "Peserta\t{$code}", 'minutes' => 30, 'track' => $track], self::ADMIN)->assertOk();
    }

    private function solutionBytes(): string
    {
        return app(ConstructMap::class)->competition('solution');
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
}
