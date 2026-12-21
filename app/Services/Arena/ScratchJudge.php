<?php

declare(strict_types=1);

namespace App\Services\Arena;

use RuntimeException;

final class ScratchJudge
{
    /** @var list<string> */
    public const VARIABLES = ['skor', 'energi', 'waktu', 'level', 'kostum', 'latar'];

    private const TRIGGERS = [
        'kanan' => 'right arrow',
        'atas' => 'up arrow',
        'spasi' => 'space',
    ];

    /** @var array<string, list<list<array{state: array<string, int|float>, history: list<array<string, int|float>>}>>> */
    private array $expectedRuns = [];

    public function __construct(
        private readonly MissionCatalog $catalog,
    ) {}

    /**
     * @param  array<string, mixed>  $project
     * @param  array{event: string, blocks: list<array<string, mixed>>}  $ref
     * @return array{ok: bool, note?: string}
     */
    public function assessScratch(array $project, array $ref, bool $trace = false): array
    {
        try {
            $targets = $project['targets'] ?? null;
            if (! is_array($targets) || ! $this->hasNonStageTarget($targets)) {
                return ['ok' => false];
            }

            $hatMaps = $this->buildHatMaps($targets);
            $expectedRuns = $this->expectedRuns($ref);
            $events = ['kanan', 'atas', 'spasi', 'bendera', $ref['event'], $ref['event']];

            foreach (BlockGrader::TEST_OFFSETS as $offsetIdx => $offset) {
                $seed = array_merge(MissionCatalog::INITIAL, [
                    'x' => (float) $offset,
                    'y' => (float) -$offset,
                    'skor' => (float) $offset,
                    'energi' => (float) $offset,
                    'ukuran' => 97.0,
                    'waktu' => (float) $offset,
                    'level' => (float) $offset,
                    'kostum' => (float) $offset,
                    'latar' => (float) $offset,
                ]);
                $world = $this->createEnvironment($targets, $hatMaps, $seed);

                foreach ($events as $evIdx => $event) {
                    $want = $expectedRuns[$offsetIdx][$evIdx];
                    $got = $this->execute($world, $event);

                    if (! $this->sameState($want['state'], $got['state'])) {
                        return ['ok' => false];
                    }
                    if ($trace) {
                        if (count($want['history']) !== count($got['history'])) {
                            return ['ok' => false];
                        }
                        foreach ($want['history'] as $i => $wantState) {
                            if (! $this->sameState($wantState, $got['history'][$i])) {
                                return ['ok' => false];
                            }
                        }
                    }
                }
            }

            return ['ok' => true];
        } catch (UnsupportedScratchBlockException $e) {
            return ['ok' => false, 'note' => $e->getMessage()];
        } catch (\Throwable) {
            return ['ok' => false, 'note' => 'Susunan skrip belum bisa diuji secara otomatis.'];
        }
    }

    /**
     * @param  array{event: string, blocks: list<array<string, mixed>>}  $ref
     * @return list<list<array{state: array<string, int|float>, history: list<array<string, int|float>>}>>
     */
    private function expectedRuns(array $ref): array
    {
        $cacheKey = json_encode($ref) ?: '';
        if (isset($this->expectedRuns[$cacheKey])) {
            return $this->expectedRuns[$cacheKey];
        }

        $runs = [];
        $events = ['kanan', 'atas', 'spasi', 'bendera', $ref['event'], $ref['event']];
        foreach (BlockGrader::TEST_OFFSETS as $offset) {
            $expected = array_merge(MissionCatalog::INITIAL, [
                'x' => (float) $offset,
                'y' => (float) -$offset,
                'skor' => (float) $offset,
                'energi' => (float) $offset,
                'ukuran' => 97.0,
                'waktu' => (float) $offset,
                'level' => (float) $offset,
                'kostum' => (float) $offset,
                'latar' => (float) $offset,
            ]);
            $row = [];
            foreach ($events as $event) {
                $want = $this->catalog->simulate($ref, $expected, $event);
                $row[] = ['state' => $want['state'], 'history' => $want['history']];
                $expected = $want['state'];
            }
            $runs[] = $row;
        }

        return $this->expectedRuns[$cacheKey] = $runs;
    }

    /**
     * @param  array<string, mixed>  $project
     * @return array{ok: bool, note?: string}
     */
    public function judgePractice(array $project): array
    {
        return $this->assessScratch($project, [
            'event' => 'bendera',
            'blocks' => [['kind' => 'change', 'value' => 'x', 'n' => 15]],
        ]);
    }

    /**
     * @param  list<mixed>  $targets
     */
    private function hasNonStageTarget(array $targets): bool
    {
        foreach ($targets as $t) {
            if (is_array($t) && empty($t['isStage'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $rawTargets
     * @return list<array<string, list<string|null>>>
     */
    private function buildHatMaps(array $rawTargets): array
    {
        $maps = [];
        foreach ($rawTargets as $t) {
            $hats = [
                'bendera' => [],
                'kanan' => [],
                'atas' => [],
                'spasi' => [],
            ];
            $blocks = is_array($t['blocks'] ?? null) ? $t['blocks'] : [];
            foreach ($blocks as $b) {
                if (! is_array($b) || empty($b['topLevel'])) {
                    continue;
                }
                $opcode = $b['opcode'] ?? '';
                $next = is_string($b['next'] ?? null) ? $b['next'] : null;
                if ($opcode === 'event_whenflagclicked') {
                    $hats['bendera'][] = $next;
                } elseif ($opcode === 'event_whenbroadcastreceived') {
                    $message = $b['fields']['BROADCAST_OPTION'][0] ?? null;
                    if (is_string($message)) {
                        $hats['msg:'.mb_strtolower($message)][] = $next;
                    }
                } elseif ($opcode === 'event_whenkeypressed') {
                    $key = $b['fields']['KEY_OPTION'][0] ?? null;
                    if ($key === 'any') {
                        $hats['kanan'][] = $next;
                        $hats['atas'][] = $next;
                        $hats['spasi'][] = $next;
                    } elseif ($key === 'right arrow') {
                        $hats['kanan'][] = $next;
                    } elseif ($key === 'up arrow') {
                        $hats['atas'][] = $next;
                    } elseif ($key === 'space') {
                        $hats['spasi'][] = $next;
                    }
                }
            }
            $maps[] = $hats;
        }

        return $maps;
    }

    /**
     * @param  list<mixed>  $rawTargets
     * @param  list<array<string, list<string|null>>>  $hatMaps
     * @param  array<string, float>  $seed
     */
    private function createEnvironment(array $rawTargets, array $hatMaps, array $seed): ScratchWorld
    {
        $originalIndex = null;
        foreach ($rawTargets as $index => $t) {
            if (is_array($t) && empty($t['isStage'])) {
                $originalIndex = $index;
                break;
            }
        }

        $shared = [];
        $targets = [];

        foreach ($rawTargets as $index => $t) {
            $isStage = ! empty($t['isStage']);
            $isPrimary = $index === $originalIndex;
            $variables = is_array($t['variables'] ?? null) ? $t['variables'] : [];
            $locals = [];

            foreach ($variables as $id => $varMeta) {
                $name = $varMeta[0] ?? '';
                $value = $varMeta[1] ?? 0;
                $assigned = in_array($name, self::VARIABLES, true) ? $seed[$name] : $value;
                if ($isStage) {
                    $shared[$id] = $assigned;
                } else {
                    $locals[$id] = $assigned;
                }
            }

            $targets[] = new ScratchTarget(
                blocks: is_array($t['blocks'] ?? null) ? $t['blocks'] : [],
                locals: $locals,
                hats: $hatMaps[$index] ?? [],
                stage: $isStage,
                primary: $isPrimary,
                x: $isPrimary ? (float) $seed['x'] : $this->numeric($t['x'] ?? 0),
                y: $isPrimary ? (float) $seed['y'] : $this->numeric($t['y'] ?? 0),
                size: $isPrimary ? (float) $seed['ukuran'] : (isset($t['size']) ? $this->numeric($t['size']) : 100.0),
                direction: isset($t['direction']) ? $this->numeric($t['direction']) : 90.0,
                variables: $variables,
            );
        }

        return new ScratchWorld($targets, $shared, $seed);
    }

    /**
     * @return array{state: array<string, float>, history: list<array<string, float>>}
     */
    private function execute(ScratchWorld $world, string $event): array
    {
        $history = [];
        $gas = 1500;

        $step = static function () use (&$gas): void {
            if (--$gas < 0) {
                throw new UnsupportedScratchBlockException('Skrip melebihi batas langkah uji.');
            }
        };

        $queue = [$event];
        $dispatched = 0;

        while ($queue !== []) {
            $key = array_shift($queue);
            if (++$dispatched > 40) {
                throw new UnsupportedScratchBlockException('Pesan siaran terlalu banyak untuk diuji.');
            }

            foreach ($world->targets as $t) {
                $hatStarts = $t->hats[$key] ?? [];
                if ($hatStarts === []) {
                    continue;
                }

                $blocks = $t->blocks;

                $read = static function (string|int $id) use ($t, $world): mixed {
                    if (array_key_exists($id, $t->locals)) {
                        return $t->locals[$id];
                    }

                    return $world->shared[$id] ?? 0;
                };

                $input = null;
                $input = function (array $b, string $key, int $depth) use (&$input, $step, $blocks, $t, $read, $event): mixed {
                    $step();
                    if ($depth > 48) {
                        throw new UnsupportedScratchBlockException('Susunan balok terlalu dalam.');
                    }

                    $raw = $b['inputs'][$key][1] ?? null;
                    if (is_array($raw) && array_is_list($raw)) {
                        return ($raw[0] ?? null) === 12 ? $read($raw[2] ?? '') : ($raw[1] ?? 0);
                    }

                    $r = is_string($raw) ? ($blocks[$raw] ?? null) : null;
                    if (! is_array($r)) {
                        return 0;
                    }

                    $get = static fn (string $k): mixed => $input($r, $k, $depth + 1);
                    $n = fn (string $k): float => $this->numeric($get($k));

                    return match ($r['opcode'] ?? '') {
                        'motion_xposition' => $t->x,
                        'motion_yposition' => $t->y,
                        'motion_direction' => $t->direction,
                        'looks_size' => $t->size,
                        'data_variable' => $read($r['fields']['VARIABLE'][1] ?? ''),
                        'operator_add' => $n('NUM1') + $n('NUM2'),
                        'operator_subtract' => $n('NUM1') - $n('NUM2'),
                        'operator_multiply' => $n('NUM1') * $n('NUM2'),
                        'operator_divide' => ($den = $n('NUM2')) == 0.0 ? INF : $n('NUM1') / $den,
                        'operator_mod' => ($m = $n('NUM2')) == 0.0 ? NAN : fmod(fmod($n('NUM1'), $m) + $m, $m),
                        'operator_round' => floor($n('NUM') + 0.5),
                        'operator_gt' => $n('OPERAND1') > $n('OPERAND2'),
                        'operator_lt' => $n('OPERAND1') < $n('OPERAND2'),
                        'operator_equals' => $this->scratchEqual($get('OPERAND1'), $get('OPERAND2')),
                        'operator_and' => $this->jsTruthy($get('OPERAND1')) && $this->jsTruthy($get('OPERAND2')),
                        'operator_or' => $this->jsTruthy($get('OPERAND1')) || $this->jsTruthy($get('OPERAND2')),
                        'operator_not' => ! $this->jsTruthy($get('OPERAND')),
                        'sensing_keypressed' => (self::TRIGGERS[$event] ?? null) === $get('KEY_OPTION'),
                        'sensing_keyoptions' => $r['fields']['KEY_OPTION'][0] ?? null,
                        default => throw new UnsupportedScratchBlockException('Penilaian otomatis belum mendukung balok '.($r['opcode'] ?? '').'.'),
                    };
                };

                $walk = null;
                $walk = function (?string $id, int $depth = 0) use (&$walk, $step, $blocks, $t, $world, $read, $input, &$history, &$queue): void {
                    if ($depth > 36) {
                        throw new UnsupportedScratchBlockException('Susunan balok terlalu dalam.');
                    }

                    while ($id !== null && $id !== '') {
                        $step();
                        $b = $blocks[$id] ?? null;
                        if (! is_array($b)) {
                            throw new RuntimeException('Susunan blok tidak lengkap.');
                        }

                        $v = fn (string $k): float => $this->numeric($input($b, $k, 0));
                        $sub = static fn (string $k): ?string => is_string($b['inputs'][$k][1] ?? null) ? $b['inputs'][$k][1] : null;
                        $changed = true;
                        $opcode = $b['opcode'] ?? '';

                        switch ($opcode) {
                            case 'motion_changexby':
                                $t->x += $v('DX');
                                break;
                            case 'motion_changeyby':
                                $t->y += $v('DY');
                                break;
                            case 'motion_setx':
                                $t->x = $v('X');
                                break;
                            case 'motion_sety':
                                $t->y = $v('Y');
                                break;
                            case 'motion_gotoxy':
                                $x = $v('X');
                                $y = $v('Y');
                                $t->x = $x;
                                $t->y = $y;
                                break;
                            case 'motion_movesteps':
                                $a = $t->direction * M_PI / 180.0;
                                $steps = $v('STEPS');
                                $t->x += sin($a) * $steps;
                                $t->y += cos($a) * $steps;
                                break;
                            case 'motion_pointindirection':
                                $t->direction = $v('DIRECTION');
                                $changed = false;
                                break;
                            case 'motion_turnright':
                                $t->direction += $v('DEGREES');
                                $changed = false;
                                break;
                            case 'motion_turnleft':
                                $t->direction -= $v('DEGREES');
                                $changed = false;
                                break;
                            case 'looks_setsizeto':
                                $t->size = $v('SIZE');
                                break;
                            case 'looks_changesizeby':
                                $t->size += $v('CHANGE');
                                break;
                            case 'data_changevariableby':
                            case 'data_setvariableto':
                                $field = $b['fields']['VARIABLE'] ?? null;
                                $varId = $field[1] ?? '';
                                $val = $opcode === 'data_setvariableto'
                                    ? $input($b, 'VALUE', 0)
                                    : $this->numeric($read($varId)) + $v('VALUE');
                                if (array_key_exists($varId, $t->locals)) {
                                    $t->locals[$varId] = $val;
                                } else {
                                    $world->shared[$varId] = $val;
                                }
                                $varName = $field[0] ?? '';
                                $changed = in_array($varName, self::VARIABLES, true);
                                break;
                            case 'control_repeat':
                                $times = max(0, (int) floor($v('TIMES') + 0.5));
                                for ($j = 0; $j < $times; $j++) {
                                    $step();
                                    $walk($sub('SUBSTACK'), $depth + 1);
                                }
                                $changed = false;
                                break;
                            case 'control_if':
                            case 'control_if_else':
                                $yes = $this->jsTruthy($input($b, 'CONDITION', 0));
                                $branch = $yes
                                    ? $sub('SUBSTACK')
                                    : ($opcode === 'control_if_else' ? $sub('SUBSTACK2') : null);
                                $walk($branch, $depth + 1);
                                $changed = false;
                                break;
                            case 'event_broadcast':
                            case 'event_broadcastandwait':
                                $queue[] = 'msg:'.mb_strtolower($this->broadcastName($b, $blocks));
                                $changed = false;
                                break;
                            case 'looks_say':
                            case 'looks_think':
                            case 'looks_show':
                            case 'looks_hide':
                            case 'data_showvariable':
                            case 'data_hidevariable':
                                $changed = false;
                                break;
                            default:
                                throw new UnsupportedScratchBlockException('Penilaian otomatis belum mendukung balok '.$opcode.'.');
                        }

                        if ($changed) {
                            $history[] = $world->state();
                        }
                        $id = is_string($b['next'] ?? null) ? $b['next'] : null;
                    }
                };

                foreach ($hatStarts as $startBlockId) {
                    $walk($startBlockId);
                }
            }
        }

        return [
            'state' => $world->state(),
            'history' => $history,
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, mixed>  $blocks
     */
    private function broadcastName(array $block, array $blocks): string
    {
        $raw = $block['inputs']['BROADCAST_INPUT'][1] ?? null;
        if (is_array($raw)) {
            return (string) ($raw[1] ?? '');
        }
        $menu = is_string($raw) ? ($blocks[$raw] ?? null) : null;
        if (is_array($menu) && ($menu['opcode'] ?? '') === 'event_broadcast_menu') {
            return (string) ($menu['fields']['BROADCAST_OPTION'][0] ?? '');
        }

        throw new UnsupportedScratchBlockException('Nama pesan siaran harus berupa pilihan pesan, bukan balok lain.');
    }

    private function numeric(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return is_nan((float) $value) ? 0.0 : (float) $value;
        }
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return 0.0;
            }
            if (is_numeric($trimmed)) {
                return (float) $trimmed;
            }
        }

        return 0.0;
    }

    private function toScratchString(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    private function scratchEqual(mixed $a, mixed $b): bool
    {
        $sa = $this->toScratchString($a);
        $sb = $this->toScratchString($b);
        $numbers = trim($sa) !== '' && trim($sb) !== '' && is_numeric($sa) && is_numeric($sb);

        return $numbers
            ? $this->close((float) $sa, (float) $sb)
            : mb_strtolower($sa) === mb_strtolower($sb);
    }

    private function jsTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null || $value === '' || $value === 0 || $value === 0.0) {
            return false;
        }
        if (is_float($value) && is_nan($value)) {
            return false;
        }

        return true;
    }

    private function close(float $a, float $b): bool
    {
        if (is_nan($a) || is_nan($b)) {
            return false;
        }

        return abs($a - $b) < 0.00001;
    }

    /**
     * @param  array<string, int|float>  $a
     * @param  array<string, int|float>  $b
     */
    private function sameState(array $a, array $b): bool
    {
        foreach (array_keys(MissionCatalog::INITIAL) as $k) {
            if (! $this->close((float) ($a[$k] ?? 0), (float) ($b[$k] ?? 0))) {
                return false;
            }
        }

        return true;
    }
}

final class UnsupportedScratchBlockException extends RuntimeException {}

final class ScratchTarget
{
    /**
     * @param  array<string, mixed>  $blocks
     * @param  array<string, mixed>  $locals
     * @param  array<string, list<string|null>>  $hats
     * @param  array<string, mixed>  $variables
     */
    public function __construct(
        public array $blocks,
        public array $locals,
        public readonly array $hats,
        public readonly bool $stage,
        public readonly bool $primary,
        public float $x,
        public float $y,
        public float $size,
        public float $direction,
        public readonly array $variables,
    ) {}
}

final class ScratchWorld
{
    private ?ScratchTarget $actor = null;

    /** @var list<array{name: string, target: ScratchTarget, id: string|int}> */
    private array $trackedVars = [];

    /**
     * @param  list<ScratchTarget>  $targets
     * @param  array<string, mixed>  $shared
     * @param  array<string, float>  $seed
     */
    public function __construct(
        public array $targets,
        public array $shared,
        private readonly array $seed,
    ) {
        foreach ($targets as $t) {
            if ($this->actor === null && $t->primary) {
                $this->actor = $t;
            }
            foreach ($t->variables as $id => $meta) {
                $name = $meta[0] ?? '';
                if (in_array($name, ScratchJudge::VARIABLES, true)) {
                    $this->trackedVars[] = ['name' => $name, 'target' => $t, 'id' => $id];
                }
            }
        }
    }

    /**
     * @return array<string, float>
     */
    public function state(): array
    {
        $result = [
            'x' => $this->actor?->x ?? 0.0,
            'y' => $this->actor?->y ?? 0.0,
            'ukuran' => $this->actor?->size ?? 100.0,
        ];
        foreach (ScratchJudge::VARIABLES as $name) {
            $result[$name] = $this->seed[$name];
        }

        foreach ($this->trackedVars as $ref) {
            $t = $ref['target'];
            $val = $t->stage ? ($this->shared[$ref['id']] ?? 0) : ($t->locals[$ref['id']] ?? 0);
            $result[$ref['name']] = is_numeric($val) ? (float) $val : 0.0;
        }

        return $result;
    }
}
