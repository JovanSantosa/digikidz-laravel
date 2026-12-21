<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ArenaException;
use App\Services\Arena\BlockGrader;
use App\Services\Arena\MissionCatalog;
use App\Services\Arena\RosterParser;
use App\Services\Arena\Sb3Reader;
use App\Services\Arena\ScratchJudge;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class ArenaEngineTest extends TestCase
{
    private MissionCatalog $catalog;

    private BlockGrader $grader;

    private ScratchJudge $judge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = new MissionCatalog;
        $this->grader = new BlockGrader($this->catalog);
        $this->judge = new ScratchJudge($this->catalog);
    }

    public function test_all_ten_missions_fail_initial_and_pass_solution(): void
    {
        $missions = $this->catalog->missions();
        $this->assertCount(10, $missions);

        foreach ($missions as $m) {
            $fresh = $this->catalog->fresh($m);
            $solution = $this->grader->solution($m['id']);

            $this->assertFalse($this->grader->pass($m['id'], $fresh), "Mission {$m['id']} fresh should fail");
            $this->assertTrue($this->grader->pass($m['id'], $solution), "Mission {$m['id']} solution should pass");

            $freshProject = $this->compileProgramToProject($fresh);
            $solProject = $this->compileProgramToProject($solution);
            $trace = in_array($m['id'], [5], true);

            $this->assertFalse($this->judge->assessScratch($freshProject, $solution, $trace)['ok'], "Scratch mission {$m['id']} fresh should fail");
            $this->assertTrue($this->judge->assessScratch($solProject, $solution, $trace)['ok'], "Scratch mission {$m['id']} solution should pass");
        }
    }

    public function test_trace_missions_reject_loop_cheating(): void
    {
        $solution5 = $this->grader->solution(5);
        $cheated5 = [
            'event' => 'spasi',
            'blocks' => [
                ['kind' => 'change', 'value' => 'skor', 'n' => 30],
            ],
        ];

        $this->assertFalse($this->grader->pass(5, $cheated5));
        $this->assertFalse($this->judge->assessScratch($this->compileProgramToProject($cheated5), $solution5, true)['ok']);
    }

    public function test_practice_judge_checks_15_steps_right(): void
    {
        $practice = $this->catalog->practice();
        $wrong = $this->compileProgramToProject($this->catalog->fresh($practice));
        $right = $this->compileProgramToProject([
            'event' => 'bendera',
            'blocks' => [['kind' => 'change', 'value' => 'x', 'n' => 15]],
        ]);

        $this->assertFalse($this->judge->judgePractice($wrong)['ok']);
        $this->assertTrue($this->judge->judgePractice($right)['ok']);
    }

    public function test_scratch_judge_reports_unsupported_block_note(): void
    {
        $project = [
            'targets' => [
                ['isStage' => true, 'variables' => [], 'blocks' => []],
                [
                    'isStage' => false,
                    'variables' => [],
                    'blocks' => [
                        'b1' => ['opcode' => 'event_whenflagclicked', 'next' => 'b2', 'topLevel' => true, 'inputs' => [], 'fields' => []],
                        'b2' => ['opcode' => 'sound_play', 'next' => null, 'topLevel' => false, 'inputs' => [], 'fields' => []],
                    ],
                ],
            ],
        ];

        $result = $this->judge->judgePractice($project);
        $this->assertFalse($result['ok']);
        $this->assertSame('Penilaian otomatis belum mendukung balok sound_play.', $result['note'] ?? null);
    }

    public function test_roster_parser_supports_multiple_delimiters_and_rejects_duplicates(): void
    {
        $parser = new RosterParser;
        $parsed = $parser->parse("Nama peserta\tKode peserta\nUrian\tT1C01\nVania;t1c02\nBudi,T1C03");
        $this->assertSame([
            ['name' => 'Urian', 'code' => 'T1C01'],
            ['name' => 'Vania', 'code' => 'T1C02'],
            ['name' => 'Budi', 'code' => 'T1C03'],
        ], $parsed);

        $this->expectException(ArenaException::class);
        $parser->parse("Urian\tT1C01\nVania\tt1c01");
    }

    public function test_sb3_reader_validates_zip_and_project_json(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'test_sb3_');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('project.json', json_encode($this->compileProgramToProject($this->grader->solution(0))));
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        $reader = new Sb3Reader;
        $project = $reader->read($bytes);
        $this->assertCount(2, $project['targets']);

        $this->expectException(ArenaException::class);
        $reader->read('not-a-zip');
    }

    public function test_scratch_judge_handles_empty_blocks_and_any_key_hat(): void
    {
        $emptyProject = [
            'targets' => [
                ['isStage' => true, 'variables' => [], 'blocks' => []],
                ['isStage' => false, 'variables' => [], 'blocks' => []],
            ],
        ];

        $this->assertFalse($this->judge->assessScratch($emptyProject, $this->grader->solution(0))['ok']);

        $anyKeyProject = [
            'targets' => [
                ['isStage' => true, 'variables' => [], 'blocks' => []],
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
                            'topLevel' => true,
                            'inputs' => [],
                            'fields' => ['KEY_OPTION' => ['right arrow', null]],
                        ],
                        'b2' => [
                            'opcode' => 'motion_changexby',
                            'next' => null,
                            'topLevel' => false,
                            'inputs' => ['DX' => [1, [4, '10']]],
                            'fields' => [],
                        ],
                    ],
                ],
            ],
        ];

        $this->assertTrue($this->judge->assessScratch($anyKeyProject, $this->grader->solution(0))['ok']);
        $this->assertTrue($this->catalog->usesTrace(5));
        $this->assertFalse($this->catalog->usesTrace(0));
    }

    public function test_level_up_mission_is_judged_through_broadcast_and_when_i_receive(): void
    {
        $solution = $this->grader->solution(9);

        $this->assertFalse($this->judge->assessScratch($this->broadcastProject(true), $solution)['ok']);
        $this->assertTrue($this->judge->assessScratch($this->broadcastProject(false), $solution)['ok']);
    }

    /**
     * @return array<string, mixed>
     */
    private function broadcastProject(bool $buggy): array
    {
        $message = [1, [11, 'naik level', 'arena-broadcast-level']];
        $blocks = [
            'k' => ['opcode' => 'event_whenkeypressed', 'next' => 'if', 'topLevel' => true, 'inputs' => [], 'fields' => ['KEY_OPTION' => ['space', null]]],
            'if' => ['opcode' => 'control_if', 'next' => null, 'topLevel' => false, 'inputs' => ['CONDITION' => [2, 'gt'], 'SUBSTACK' => [2, 'send']], 'fields' => []],
            'gt' => ['opcode' => 'operator_gt', 'next' => null, 'topLevel' => false, 'inputs' => ['OPERAND1' => [3, 'skorVar', [10, '']], 'OPERAND2' => [1, [10, '9']]], 'fields' => []],
            'skorVar' => ['opcode' => 'data_variable', 'next' => null, 'topLevel' => false, 'inputs' => [], 'fields' => ['VARIABLE' => ['skor', 'arena-score']]],
            'send' => ['opcode' => 'event_broadcast', 'next' => null, 'topLevel' => false, 'inputs' => ['BROADCAST_INPUT' => $message], 'fields' => []],
            'recv' => ['opcode' => 'event_whenbroadcastreceived', 'next' => 'lvl', 'topLevel' => true, 'inputs' => [], 'fields' => ['BROADCAST_OPTION' => ['naik level', 'arena-broadcast-level']]],
            'lvl' => ['opcode' => 'data_changevariableby', 'next' => 'reset', 'topLevel' => false, 'inputs' => ['VALUE' => [1, [4, '1']]], 'fields' => ['VARIABLE' => ['level', 'arena-level']]],
            'reset' => [
                'opcode' => $buggy ? 'data_changevariableby' : 'data_setvariableto',
                'next' => null,
                'topLevel' => false,
                'inputs' => ['VALUE' => [1, [4, '0']]],
                'fields' => ['VARIABLE' => ['skor', 'arena-score']],
            ],
        ];

        return [
            'targets' => [
                ['isStage' => true, 'variables' => ['arena-score' => ['skor', 0], 'arena-level' => ['level', 1]], 'blocks' => [], 'broadcasts' => ['arena-broadcast-level' => 'naik level']],
                ['isStage' => false, 'variables' => [], 'blocks' => $blocks, 'x' => 0, 'y' => 0, 'size' => 100, 'direction' => 90],
            ],
        ];
    }

    /**
     * @param  array{event: string, blocks: list<array<string, mixed>>}  $p
     * @return array<string, mixed>
     */
    private function compileProgramToProject(array $p): array
    {
        $ids = ['skor' => 'arena-score', 'energi' => 'arena-energy', 'waktu' => 'arena-time', 'level' => 'arena-level', 'kostum' => 'arena-costume', 'latar' => 'arena-backdrop'];
        $blocks = [];
        $seq = 0;

        $add = static function (string $opcode, ?string $parent = null, array $inputs = [], array $fields = [], bool $topLevel = false) use (&$blocks, &$seq): string {
            $id = 'b'.(++$seq);
            $blocks[$id] = [
                'opcode' => $opcode,
                'next' => null,
                'parent' => $parent,
                'inputs' => $inputs,
                'fields' => $fields,
                'shadow' => false,
                'topLevel' => $topLevel,
            ];

            return $id;
        };

        $val = static fn (int $n): array => [1, [4, (string) $n]];
        $keyMap = ['kanan' => 'right arrow', 'atas' => 'up arrow', 'spasi' => 'space'];

        $previous = $add(
            $p['event'] === 'bendera' ? 'event_whenflagclicked' : 'event_whenkeypressed',
            null,
            [],
            $p['event'] === 'bendera' ? [] : ['KEY_OPTION' => [$keyMap[$p['event']], null]],
            true,
        );
        $firstChild = false;
        $stack = [];

        foreach ($p['blocks'] as $b) {
            if ($b['kind'] === 'end') {
                $previous = array_pop($stack);
                $firstChild = false;

                continue;
            }
            if ($b['kind'] === 'repeat') {
                $id = $add('control_repeat', $previous, ['TIMES' => $val($b['n'])]);
            } elseif ($b['kind'] === 'if') {
                $id = $add('control_if', $previous);
                $opCode = ['<' => 'operator_lt', '>' => 'operator_gt', '=' => 'operator_equals'][$b['op']];
                $op = $add($opCode, $id);
                if (isset($ids[$b['value']])) {
                    $atom = $add('data_variable', $op, [], ['VARIABLE' => [$b['value'], $ids[$b['value']]]]);
                } else {
                    $atomOp = ['x' => 'motion_xposition', 'y' => 'motion_yposition', 'ukuran' => 'looks_size'][$b['value']];
                    $atom = $add($atomOp, $op);
                }
                $blocks[$op]['inputs'] = [
                    'OPERAND1' => [3, $atom, [10, '']],
                    'OPERAND2' => [1, [10, (string) $b['n']]],
                ];
                $blocks[$id]['inputs']['CONDITION'] = [2, $op];
            } else {
                $isSet = ($b['mode'] ?? $b['kind']) === 'set';
                $ops = $isSet
                    ? ['x' => ['motion_setx', 'X'], 'y' => ['motion_sety', 'Y'], 'ukuran' => ['looks_setsizeto', 'SIZE']]
                    : ['x' => ['motion_changexby', 'DX'], 'y' => ['motion_changeyby', 'DY'], 'ukuran' => ['looks_changesizeby', 'CHANGE']];
                [$opCode, $inputKey] = $ops[$b['value']] ?? [$isSet ? 'data_setvariableto' : 'data_changevariableby', 'VALUE'];
                $id = $add(
                    $opCode,
                    $previous,
                    [$inputKey => $val($b['n'])],
                    isset($ids[$b['value']]) ? ['VARIABLE' => [$b['value'], $ids[$b['value']]]] : [],
                );
            }

            if ($firstChild) {
                $blocks[$previous]['inputs']['SUBSTACK'] = [2, $id];
            } else {
                $blocks[$previous]['next'] = $id;
            }
            $previous = $id;
            $firstChild = $b['kind'] === 'if' || $b['kind'] === 'repeat';
            if ($firstChild) {
                $stack[] = $id;
            }
        }

        return [
            'targets' => [
                ['isStage' => true, 'variables' => array_map(static fn (string $name): array => [$name, 0], array_flip($ids)), 'blocks' => []],
                ['isStage' => false, 'variables' => [], 'blocks' => $blocks, 'x' => 0, 'y' => 0, 'size' => 100, 'direction' => 90],
            ],
        ];
    }
}
