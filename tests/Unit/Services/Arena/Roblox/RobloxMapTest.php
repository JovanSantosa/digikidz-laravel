<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Arena\Roblox;

use App\Exceptions\ArenaException;
use App\Services\Arena\Roblox\LuauRunner;
use App\Services\Arena\Roblox\Rbxl\RbxlReader;
use App\Services\Arena\Roblox\RobloxJudge;
use App\Services\Arena\Roblox\RobloxMap;
use App\Services\Arena\Roblox\RobloxMissions;
use PHPUnit\Framework\TestCase;

final class RobloxMapTest extends TestCase
{
    private function map(): RobloxMap
    {
        return new RobloxMap(new RobloxMissions);
    }

    private function judge(): RobloxJudge
    {
        $runner = new LuauRunner(getenv('LUAU_BINARY') ?: 'luau');
        if (! $runner->available()) {
            $this->markTestSkipped('CLI Luau tidak tersedia.');
        }

        return new RobloxJudge(new RobloxMissions, $runner);
    }

    public function test_map_roundtrips_with_ten_named_houses_and_scripts(): void
    {
        $document = RbxlReader::read($this->map()->competition('starter'));
        $workspace = $document->find('Workspace');
        $names = array_map(fn (int $ref): string => $document->get($ref)['name'], $document->children($workspace));

        $this->assertContains('Lobby', $names);
        $this->assertContains('Misi01_PetiHarta', $names);
        $this->assertContains('Misi10_BalapanWaktu', $names);
        $this->assertCount(10, array_filter($names, fn (string $n): bool => (bool) preg_match('/^Misi\d\d_/', $n)));
        $this->assertStringContainsString('Value', $document->get($document->find('Workspace/Misi01_PetiHarta/Peti/SkripPeti'))['props']['Source']);
    }

    public function test_reader_rejects_xml_truncated_and_garbage_files(): void
    {
        foreach (['<roblox xmlns="x"></roblox>', 'sampah', substr($this->map()->practice('starter'), 0, 200)] as $bytes) {
            try {
                RbxlReader::read($bytes);
                $this->fail('Berkas rusak harus ditolak.');
            } catch (ArenaException $e) {
                $this->assertSame(400, $e->getCode() ?: 400);
            }
        }
    }

    public function test_starter_map_fails_every_mission_and_solution_passes_all(): void
    {
        $judge = $this->judge();

        $starter = $judge->judgeAll(RbxlReader::read($this->map()->competition('starter')));
        $this->assertSame(array_fill(0, 10, false), array_column($starter, 'ok'));

        $solution = $judge->judgeAll(RbxlReader::read($this->map()->competition('solution')));
        $this->assertSame(array_fill(0, 10, true), array_column($solution, 'ok'));

        $this->assertFalse($judge->judgePractice(RbxlReader::read($this->map()->practice('starter')))['ok']);
        $this->assertTrue($judge->judgePractice(RbxlReader::read($this->map()->practice('solution')))['ok']);
    }

    public function test_deleted_house_fails_only_that_mission(): void
    {
        $judge = $this->judge();
        $bytes = $this->map()->competition('solution');
        $bytes = str_replace('Misi03_PohonTumbuh', 'Rumah03_Lainnyaaaa', $bytes);

        $results = $judge->judgeAll(RbxlReader::read($bytes));

        $this->assertFalse($results[2]['ok']);
        $this->assertStringContainsString('tidak ditemukan', $results[2]['note']);
        $this->assertTrue($results[0]['ok']);
    }

    public function test_reads_a_map_saved_by_studio_with_zstd_chunks_and_extra_instances(): void
    {
        $bytes = (string) file_get_contents(__DIR__.'/../../../../Fixtures/roblox/studio-saved.rbxl');
        $document = RbxlReader::read($bytes);

        $this->assertSame(306, $document->count());
        $this->assertNotNull($document->find('Workspace/Misi01_PetiHarta/Peti/SkripPeti'));

        $results = $this->judge()->judgeAll($document);

        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[2]['ok']);
        $this->assertFalse($results[1]['ok']);
        $this->assertFalse($results[6]['ok']);
    }
}
