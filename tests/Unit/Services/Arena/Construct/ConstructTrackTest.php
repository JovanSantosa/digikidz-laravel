<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\Construct\ConstructEvents as E;
use App\Services\Arena\Construct\ConstructJudge;
use App\Services\Arena\Construct\ConstructMap;
use App\Services\Arena\Construct\ConstructMissions;
use App\Services\Arena\Construct\ConstructProject;
use App\Services\Arena\Construct\ConstructTrack;
use Tests\TestCase;
use ZipArchive;

final class ConstructTrackTest extends TestCase
{
    private ConstructMap $map;

    private ConstructTrack $track;

    protected function setUp(): void
    {
        parent::setUp();
        $project = new ConstructProject;
        $this->map = new ConstructMap($project);
        $missions = new ConstructMissions;
        $this->track = new ConstructTrack($missions, $this->map, $project, new ConstructJudge($missions));
    }

    public function test_starter_fails_every_mission_and_the_solution_passes_every_mission(): void
    {
        $starter = $this->track->assessBundle($this->map->competition('starter'));
        $solution = $this->track->assessBundle($this->map->competition('solution'));

        $this->assertCount(10, $starter);
        $this->assertSame(array_fill(0, 10, false), array_column($starter, 'ok'));
        $this->assertSame(array_fill(0, 10, true), array_column($solution, 'ok'));
        foreach ($starter as $result) {
            $this->assertNotSame('', $result['note'] ?? '');
        }
    }

    public function test_practice_starter_fails_and_practice_solution_passes(): void
    {
        $this->assertFalse($this->track->assess($this->track->practiceStarter(), -1)['ok']);
        $this->assertTrue($this->track->assess($this->map->practice('solution'), -1)['ok']);
    }

    public function test_assess_returns_the_requested_mission_from_the_bundle(): void
    {
        $solution = $this->map->competition('solution');

        $this->assertTrue($this->track->assess($solution, 4)['ok']);
        $this->assertFalse($this->track->assess($this->map->competition('starter'), 4)['ok']);
    }

    public function test_exposes_ten_missions_without_answer_keys(): void
    {
        $this->assertSame(10, $this->track->missionCount());
        $this->assertSame('c3p', $this->track->extension());
        foreach ($this->track->publicMissions() as $mission) {
            $this->assertSame(['id', 'title', 'titleEn', 'topic', 'level', 'goal', 'goalEn', 'hint'], array_keys($mission));
        }
        $this->assertSame(-1, $this->track->practiceMission()['id']);
    }

    public function test_project_contains_layouts_sprites_and_backgrounds_for_every_mission(): void
    {
        $zip = $this->openZip($this->map->competition('solution'));
        $this->assertNotFalse($zip->locateName('project.c3proj'));
        for ($i = 1; $i <= 10; $i++) {
            $name = sprintf('Misi %02d', $i);
            $this->assertNotFalse($zip->locateName("layouts/{$name}.json"), $name);
            $this->assertNotFalse($zip->locateName(sprintf('eventSheets/Misi%02d.json', $i)));
            $layout = json_decode((string) $zip->getFromName("layouts/{$name}.json"), true);
            $this->assertSame(['Latar', 'Main'], array_column($layout['layers'], 'name'));
            $this->assertNotEmpty($layout['layers'][0]['instances']);
            $this->assertNotEmpty($layout['layers'][1]['instances']);
            $brief = (string) collect($layout['layers'][1]['instances'])->firstWhere('type', 'Soal')['properties']['text'];
            $this->assertStringStartsWith(sprintf('SOAL MISI %02d:', $i), $brief);
            $this->assertStringContainsString($this->track->publicMissions()[$i - 1]['goal'], $brief);
        }
        $this->assertNotFalse($zip->locateName('images/digi1-animation 1-000.png'));
        $this->assertNotFalse($zip->locateName('images/latarrumput.png'));
        $zip->close();
    }

    public function test_a_different_valid_fix_is_accepted(): void
    {
        $steering = [
            E::block([E::keyDown(E::KEY_UP)], [E::action('simulate-control', 'Mobil3', ['control' => 'up']) + ['behaviorType' => 'Car']]),
            E::block([E::keyDown(E::KEY_RIGHT)], [E::action('simulate-control', 'Mobil3', ['control' => 'right']) + ['behaviorType' => 'Car']]),
        ];
        $bytes = $this->mutate($this->map->competition('starter'), function (array &$files) use ($steering): void {
            $files['eventSheets/Misi03.json'] = E::sheet('Misi03', $steering);
        });
        $this->assertTrue($this->track->assess($bytes, 2)['ok']);

        $faster = $this->mutate($this->map->competition('solution'), function (array &$files): void {
            $files['eventSheets/Misi02.json'] = str_replace('+ 4', '+ 6', str_replace('- 4', '- 6', $files['eventSheets/Misi02.json']));
        });
        $this->assertTrue($this->track->assess($faster, 1)['ok']);
    }

    public function test_a_fix_that_only_looks_right_is_still_rejected(): void
    {
        $bytes = $this->mutate($this->map->competition('solution'), function (array &$files): void {
            $files['eventSheets/Misi01.json'] = str_replace('"Koin1"', '"Digi1"', $files['eventSheets/Misi01.json']);
        });

        $results = $this->track->assessBundle($bytes);
        $this->assertFalse($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
    }

    public function test_a_missing_layout_fails_only_that_mission(): void
    {
        $bytes = $this->mutate($this->map->competition('solution'), function (array &$files): void {
            unset($files['layouts/Misi 05.json']);
        });

        $results = $this->track->assessBundle($bytes);
        $this->assertFalse($results[4]['ok']);
        $this->assertStringContainsString('Misi 05', $results[4]['note']);
        $this->assertTrue($results[3]['ok']);
        $this->assertTrue($results[5]['ok']);
    }

    public function test_an_endless_loop_is_stopped_with_a_note(): void
    {
        $bytes = $this->mutate($this->map->competition('solution'), function (array &$files): void {
            $files['eventSheets/Misi01.json'] = E::sheet('Misi01', [
                E::variable('SkorKoin', 0),
                E::block([E::onCollision('Digi1', 'Koin1')], [E::action('destroy', 'Koin1')]),
                E::block([E::everyTick()], array_fill(0, 3, E::action('create-object', 'System', ['object-to-create' => 'Koin1', 'layer' => '"Main"', 'x' => '1', 'y' => '1']))),
            ]);
        });

        $result = $this->track->assess($bytes, 0);
        $this->assertFalse($result['ok']);
    }

    public function test_rejects_files_that_are_not_construct_projects(): void
    {
        $this->expectException(ArenaException::class);
        $this->track->assessBundle('bukan zip');
    }

    public function test_rejects_a_zip_without_a_project_file(): void
    {
        $this->expectException(ArenaException::class);
        $this->track->assessBundle($this->zipOf(['halo.txt' => 'x']));
    }

    public function test_uses_the_course_event_vocabulary(): void
    {
        $sheet = json_decode((string) $this->openZip($this->map->competition('solution'))->getFromName('eventSheets/Misi10.json'), true);
        $ids = [];
        array_walk_recursive($sheet, static function ($value, $key) use (&$ids): void {
            if ($key === 'id') {
                $ids[$value] = true;
            }
        });
        foreach (['on-collision-with-another-object', 'spawn-another-object', 'set-angle-toward-position', 'is-outside-layout', 'destroy'] as $id) {
            $this->assertArrayHasKey($id, $ids);
        }
    }

    /**
     * @param  callable(array<string, string|array<string, mixed>>): void  $change
     */
    private function mutate(string $bytes, callable $change): string
    {
        $zip = $this->openZip($bytes);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        $change($files);
        foreach ($files as $name => $content) {
            if (is_array($content)) {
                $files[$name] = (string) json_encode($content);
            }
        }

        return $this->zipOf($files);
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zipOf(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'c3t_');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private function openZip(string $bytes): ZipArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'c3t_');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $zip->open($path);
        register_shutdown_function(static fn () => @unlink($path));

        return $zip;
    }
}
