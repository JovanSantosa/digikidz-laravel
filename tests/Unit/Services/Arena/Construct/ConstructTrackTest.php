<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\Construct\ConstructEvents as E;
use App\Services\Arena\Construct\ConstructJudge;
use App\Services\Arena\Construct\ConstructMissions;
use App\Services\Arena\Construct\ConstructProject;
use App\Services\Arena\Construct\ConstructTrack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class ConstructTrackTest extends TestCase
{
    private ConstructMissions $missions;

    private ConstructProject $project;

    private ConstructTrack $track;

    protected function setUp(): void
    {
        parent::setUp();
        $this->missions = new ConstructMissions;
        $this->project = new ConstructProject;
        $this->track = new ConstructTrack($this->missions, $this->project, new ConstructJudge);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function missionIds(): array
    {
        return [
            'practice' => [-1],
            'mission 1' => [0],
            'mission 2' => [1],
            'mission 3' => [2],
            'mission 4' => [3],
            'mission 5' => [4],
        ];
    }

    #[DataProvider('missionIds')]
    public function test_starter_project_fails_and_reference_solution_passes(int $id): void
    {
        $mission = $this->missions->find($id);

        $starter = $this->track->assess($this->track->starter($id), $id);
        $solution = $this->track->assess($this->project->build($mission['solution'], 'solusi'), $id);

        $this->assertSame(['ok' => false], $starter);
        $this->assertSame(['ok' => true], $solution);
    }

    public function test_exposes_five_missions_without_answer_keys(): void
    {
        $missions = $this->track->publicMissions();

        $this->assertCount(5, $missions);
        $this->assertSame(['id', 'title', 'titleEn', 'topic', 'level', 'goal', 'goalEn'], array_keys($missions[0]));
        $this->assertSame(5, $this->track->missionCount());
    }

    public function test_hardcoding_the_final_value_is_rejected(): void
    {
        $hardcoded = E::sheet('Event sheet 1', [
            E::variable('skor', 0),
            E::block([E::onKey(E::KEY_SPACE)], [E::set('skor', 15)]),
        ]);

        $result = $this->track->assess($this->project->build($hardcoded, 'curang'), 0);

        $this->assertSame(['ok' => false], $result);
    }

    public function test_alternative_solution_using_expressions_passes(): void
    {
        $alternative = E::sheet('Event sheet 1', [
            E::variable('jarak', 0),
            E::block([E::onKey(E::KEY_RIGHT), $this->repeatExpression('2 + 3')], [E::add('jarak', 1 + 2)]),
        ]);

        $result = $this->track->assess($this->project->build($alternative, 'alternatif'), 3);

        $this->assertSame(['ok' => true], $result);
    }

    public function test_disabled_event_is_ignored(): void
    {
        $solution = $this->missions->find(0)['solution'];
        $solution['events'][1]['disabled'] = true;

        $result = $this->track->assess($this->project->build($solution, 'nonaktif'), 0);

        $this->assertSame(['ok' => false], $result);
    }

    public function test_unsupported_condition_fails_with_a_note_naming_it(): void
    {
        $sheet = E::sheet('Event sheet 1', [
            E::variable('skor', 0),
            E::block([['id' => 'trigger-once-while-true', 'objectClass' => 'System'], E::onKey(E::KEY_SPACE)], [E::add('skor', 5)]),
            E::block([E::onKey(E::KEY_SPACE), ['id' => 'pick-nth', 'objectClass' => 'System']], [E::add('skor', 5)]),
        ]);

        $result = (new ConstructJudge)->assess([$sheet], [['keys' => [32], 'expect' => ['skor' => 5]]]);

        $this->assertSame(['ok' => false, 'note' => 'Penilai belum mendukung kondisi: trigger-once-while-true, pick-nth.'], $result);
    }

    public function test_else_event_runs_only_when_the_previous_event_did_not(): void
    {
        $sheet = E::sheet('Event sheet 1', [
            E::variable('x', 0),
            E::block([E::onKey(E::KEY_SPACE)], [], [
                E::block([E::compare('x', E::LESS, 1)], [E::set('x', 10)]),
                E::block([['id' => 'else', 'objectClass' => 'System']], [E::set('x', 99)]),
            ]),
        ]);
        $judge = new ConstructJudge;

        $this->assertSame(['x' => 10], $judge->run([$sheet], [32]));
        $this->assertSame(['x' => 99], $judge->run([$sheet], [32, 32]));
    }

    public function test_runaway_repeat_is_stopped_instead_of_hanging(): void
    {
        $sheet = E::sheet('Event sheet 1', [
            E::variable('x', 0),
            E::block([E::onStart(), E::repeat(5000)], [E::add('x', 1)], [E::block([E::repeat(5000)], [E::add('x', 1)])]),
        ]);

        $result = (new ConstructJudge)->assess([$sheet], [['keys' => [], 'expect' => ['x' => 1]]]);

        $this->assertSame(['ok' => false], $result);
    }

    public function test_rejects_a_file_that_is_not_a_zip_archive(): void
    {
        $this->expectException(ArenaException::class);
        $this->expectExceptionMessage('Berkas .c3p tidak valid.');

        $this->track->assess('bukan zip', 0);
    }

    public function test_rejects_an_archive_without_the_project_index(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'c3p_test_');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'kosong');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        $this->expectException(ArenaException::class);
        $this->expectExceptionMessage('Berkas proyek Construct tidak lengkap.');

        $this->track->assess($bytes, 0);
    }

    public function test_reports_missing_event_sheet_for_a_project_without_any(): void
    {
        $sheetless = $this->project->build(E::sheet('Event sheet 1', []), 'kosong');

        $result = $this->track->assess($this->withoutEventSheets($sheetless), 0);

        $this->assertSame(['ok' => false, 'note' => 'Event sheet tidak ditemukan di proyek ini.'], $result);
    }

    public function test_rejects_unknown_mission(): void
    {
        $this->expectException(ArenaException::class);
        $this->expectExceptionMessage('Misi tidak ditemukan.');

        $this->track->starter(9);
    }

    /**
     * @return array<string, mixed>
     */
    private function repeatExpression(string $count): array
    {
        $condition = E::repeat(1);
        $condition['parameters']['count'] = $count;

        return $condition;
    }

    private function withoutEventSheets(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'c3p_test_');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->deleteName('eventSheets/Event sheet 1.json');
        $zip->close();
        $result = (string) file_get_contents($path);
        unlink($path);

        return $result;
    }
}
