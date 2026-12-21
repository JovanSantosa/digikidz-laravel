<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Menjalankan event sheet Construct: kondisi memilih instance (SOL), aksi bekerja pada instance terpilih,
 * lalu sub-event mewarisi pilihan tersebut. Kondisi atau aksi yang belum dikenal dicatat, bukan ditebak.
 */
final class EventRunner
{
    private const MAX_OPERATIONS = 400_000;

    private const MAX_LOOP = 5000;

    private const TRIGGERS = ['on-start-of-layout', 'on-key-pressed', 'on-key-released', 'on-click', 'on-object-clicked', 'on-any-key-pressed', 'on-double-click'];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @var array<string, float> */
    private array $timers = [];

    /** @var array<string, bool> */
    private array $once = [];

    /** @var list<array{at: float, actions: list<array<string, mixed>>, sol: array<string, list<Instance>>}> */
    private array $waits = [];

    /** @var array<string, true> */
    private array $touchNow = [];

    /** @var array<string, true> */
    private array $touchPrev = [];

    /** @var array<string, Instance> */
    private array $current = [];

    private ?Instance $self = null;

    private int $loopIndex = 0;

    private int $operations = 0;

    /** @var array<string, mixed>|null */
    private ?array $trigger = null;

    public function __construct(private readonly Engine $engine) {}

    public function reset(?string $sheet): void
    {
        $this->events = [];
        $this->timers = [];
        $this->once = [];
        $this->waits = [];
        $this->touchNow = [];
        $this->touchPrev = [];
        $this->current = [];
        $this->self = null;
        $this->operations = 0;
        if ($sheet !== null) {
            $this->events = $this->load($sheet, []);
        }
    }

    /**
     * @param  list<string>  $visited
     * @return list<array<string, mixed>>
     */
    private function load(string $sheet, array $visited): array
    {
        if (in_array($sheet, $visited, true)) {
            return [];
        }
        $visited[] = $sheet;
        $events = $this->engine->project['sheets'][$sheet]['events'] ?? [];

        return $this->expandIncludes(is_array($events) ? $events : [], $visited);
    }

    /**
     * @param  array<int, mixed>  $events
     * @param  list<string>  $visited
     * @return list<array<string, mixed>>
     */
    private function expandIncludes(array $events, array $visited): array
    {
        $result = [];
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }
            if (($event['eventType'] ?? '') === 'include' && is_string($event['includeSheet'] ?? null)) {
                array_push($result, ...$this->load($event['includeSheet'], $visited));

                continue;
            }
            $result[] = $event;
        }

        return $result;
    }

    public function start(): void
    {
        $this->trigger('on-start-of-layout', []);
    }

    // --- Pemicu dan tick --------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data
     */
    public function trigger(string $id, array $data): void
    {
        $this->walkTriggers($this->events, $id, $data, '');
    }

    /**
     * @param  array<int, mixed>  $events
     * @param  array<string, mixed>  $data
     */
    private function walkTriggers(array $events, string $id, array $data, string $path): void
    {
        foreach ($events as $index => $event) {
            if (! is_array($event) || ! empty($event['disabled'])) {
                continue;
            }
            $here = $path.$index.'.';
            if (($event['eventType'] ?? '') === 'group') {
                if (($event['isActiveOnStart'] ?? true) !== false) {
                    $this->walkTriggers($event['children'] ?? [], $id, $data, $here);
                }

                continue;
            }
            if (($event['eventType'] ?? '') !== 'block') {
                continue;
            }
            $first = $event['conditions'][0] ?? null;
            if (is_array($first) && ($first['id'] ?? '') === $id) {
                $this->trigger = ['id' => $id, 'data' => $data];
                $this->execute($event, [], $here, null);
                $this->trigger = null;
            }
        }
    }

    public function tick(): void
    {
        foreach ($this->waits as $i => $wait) {
            if ($wait['at'] <= $this->engine->time + 1e-9) {
                unset($this->waits[$i]);
                $this->runActions($wait['actions'], $wait['sol']);
            }
        }
        $this->waits = array_values($this->waits);
        $this->runList($this->events, [], '');
    }

    public function finishTick(): void
    {
        $this->touchPrev = $this->touchNow;
        $this->touchNow = [];
    }

    /**
     * @param  array<int, mixed>  $events
     * @param  array<string, list<Instance>>  $sol
     */
    private function runList(array $events, array $sol, string $path): void
    {
        $previous = null;
        foreach ($events as $index => $event) {
            if (! is_array($event) || ! empty($event['disabled'])) {
                continue;
            }
            $type = $event['eventType'] ?? '';
            $here = $path.$index.'.';
            if ($type === 'group') {
                if (($event['isActiveOnStart'] ?? true) !== false) {
                    $this->runList($event['children'] ?? [], $sol, $here);
                }

                continue;
            }
            if ($type !== 'block') {
                continue;
            }
            $first = $event['conditions'][0]['id'] ?? '';
            if (in_array($first, self::TRIGGERS, true)) {
                continue;
            }
            $previous = $this->execute($event, $sol, $here, $previous);
        }
    }

    // --- Satu event --------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, list<Instance>>  $sol
     */
    private function execute(array $event, array $sol, string $path, ?bool $previous): bool
    {
        $this->spend();
        $conditions = is_array($event['conditions'] ?? null) ? $event['conditions'] : [];
        $loops = 1;
        $loopOver = null;
        $isElse = false;
        $orBlock = ! empty($event['isOrBlock']);

        $met = true;
        if ($orBlock && $conditions !== []) {
            $met = false;
            $union = [];
            foreach ($conditions as $i => $condition) {
                $local = $sol;
                if ($this->condition($condition, $local, $path.$i, $i)) {
                    $met = true;
                    foreach ($local as $type => $list) {
                        $union[$type] = array_values(array_unique([...($union[$type] ?? []), ...$list], SORT_REGULAR));
                    }
                }
            }
            if ($met) {
                $sol = $union + $sol;
            }
        } else {
            foreach ($conditions as $i => $condition) {
                if (! is_array($condition)) {
                    continue;
                }
                $id = $condition['id'] ?? '';
                if ($id === 'else') {
                    $isElse = true;
                    if ($previous !== false) {
                        $met = false;

                        break;
                    }

                    continue;
                }
                if ($id === 'repeat') {
                    $loops = min(self::MAX_LOOP, max(0, (int) floor(Expression::number($this->value($condition, 'count')))));

                    continue;
                }
                if ($id === 'for-each') {
                    $type = $this->engine->typeName((string) ($condition['parameters']['object'] ?? $condition['objectClass'] ?? ''));
                    $loopOver = $type === null ? [] : ($sol[$type] ?? $this->engine->alive($type));
                    $loopOver = array_values(array_filter($loopOver, static fn (Instance $x): bool => ! $x->dead));

                    continue;
                }
                if (! $this->condition($condition, $sol, $path.$i, $i)) {
                    $met = false;

                    break;
                }
            }
        }

        $usesOnce = false;
        foreach ($conditions as $condition) {
            if (is_array($condition) && in_array($condition['id'] ?? '', ['trigger-once-while-true', 'trigger-once'], true)) {
                $usesOnce = true;
            }
        }
        if ($usesOnce) {
            if (! $met) {
                $this->once[$path] = false;
            } elseif ($this->once[$path] ?? false) {
                $met = false;
            } else {
                $this->once[$path] = true;
            }
        }

        if (! $met) {
            return false;
        }

        $actions = is_array($event['actions'] ?? null) ? $event['actions'] : [];
        $children = is_array($event['children'] ?? null) ? $event['children'] : [];
        $count = $loopOver !== null ? count($loopOver) : $loops;
        $savedLoop = $this->loopIndex;
        for ($n = 0; $n < $count; $n++) {
            $this->spend();
            $this->loopIndex = $n;
            $local = $sol;
            if ($loopOver !== null) {
                $item = $loopOver[$n];
                $local[$item->type] = [$item];
            }
            $local = $this->runActions($actions, $local);
            $this->runList($children, $local, $path);
        }
        $this->loopIndex = $savedLoop;

        return true;
    }

    private function spend(): void
    {
        if (++$this->operations > self::MAX_OPERATIONS) {
            throw new SimulationException('Event berjalan terlalu lama (kemungkinan perulangan tanpa akhir).');
        }
    }

    // --- Kondisi ----------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     */
    private function condition(array $c, array &$sol, string $key, int $index): bool
    {
        $id = (string) ($c['id'] ?? '');
        $class = (string) ($c['objectClass'] ?? '');
        $inverted = ! empty($c['isInverted']);

        if ($class === 'System') {
            return $this->systemCondition($id, $c, $sol, $key, $index) xor $inverted;
        }
        if ($class === 'Keyboard') {
            $result = match ($id) {
                'key-is-down' => $this->engine->keyDown((int) $this->value($c, 'key')),
                'on-key-pressed', 'on-key-released' => $index === 0 && $this->trigger !== null && $this->trigger['id'] === $id && (int) ($this->trigger['data']['key'] ?? -1) === (int) $this->value($c, 'key'),
                'on-any-key-pressed' => $index === 0 && $this->trigger !== null && $this->trigger['id'] === $id,
                default => $this->unknown('kondisi Keyboard "'.$id.'"'),
            };

            return $result xor $inverted;
        }
        if ($class === 'Mouse') {
            return $this->mouseCondition($id, $c, $sol, $index) xor $inverted;
        }

        $type = $this->engine->typeName($class);
        if ($type === null) {
            return $this->unknown('objek "'.$class.'"');
        }

        return $this->objectCondition($type, $id, $c, $sol);
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     */
    private function systemCondition(string $id, array $c, array &$sol, string $key, int $index): bool
    {
        switch ($id) {
            case 'every-tick':
                return true;
            case 'on-start-of-layout':
                return $index === 0 && $this->trigger !== null && $this->trigger['id'] === $id;
            case 'compare-eventvar':
                $name = (string) ($c['parameters']['variable'] ?? '');

                return $this->compare($this->engine->vars[$name] ?? 0, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'value'));
            case 'compare-boolean-eventvar':
                return Expression::truthy($this->engine->vars[(string) ($c['parameters']['variable'] ?? '')] ?? 0);
            case 'compare-two-values':
                return $this->compare($this->value($c, 'first-value'), (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'second-value'));
            case 'every-x-seconds':
                $interval = max(0.001, Expression::number($this->value($c, 'interval-seconds')));
                $due = $this->timers[$key] ??= $this->engine->time + $interval;
                if ($this->engine->time + 1e-9 >= $due) {
                    $this->timers[$key] = $due + $interval;

                    return true;
                }

                return false;
            case 'trigger-once-while-true':
            case 'trigger-once':
                return true;
            case 'pick-all':
                $type = $this->engine->typeName((string) ($c['parameters']['object'] ?? ''));
                if ($type !== null) {
                    $sol[$type] = $this->engine->alive($type);
                }

                return true;
            case 'pick-by-comparison':
                return $this->pickByComparison($c, $sol);
            case 'is-group-active':
                return true;
        }

        return $this->unknown('kondisi System "'.$id.'"');
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     */
    private function pickByComparison(array $c, array &$sol): bool
    {
        $type = $this->engine->typeName((string) ($c['parameters']['object'] ?? ''));
        if ($type === null) {
            return false;
        }
        $picked = [];
        foreach ($this->candidates($type, $sol) as $instance) {
            $this->self = $instance;
            $left = $this->value($c, 'expression');
            if ($this->compare($left, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'value'))) {
                $picked[] = $instance;
            }
        }
        $this->self = null;
        $sol[$type] = $picked;

        return $picked !== [];
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     */
    private function mouseCondition(string $id, array $c, array &$sol, int $index): bool
    {
        if ($id === 'on-click' || $id === 'on-double-click') {
            return $index === 0 && $this->trigger !== null && $this->trigger['id'] === 'on-click';
        }
        if ($id === 'on-object-clicked') {
            if ($index !== 0 || $this->trigger === null || $this->trigger['id'] !== 'on-object-clicked') {
                return false;
            }
            $type = $this->engine->typeName((string) ($c['parameters']['object-clicked'] ?? ''));
            if ($type === null) {
                return false;
            }
            $hits = array_values(array_filter(
                $this->candidates($type, $sol),
                fn (Instance $i): bool => $i->visible && Geometry::contains($i, (float) $this->trigger['data']['x'], (float) $this->trigger['data']['y']),
            ));
            if ($hits === []) {
                return false;
            }
            $sol[$type] = $hits;

            return true;
        }
        if ($id === 'is-over-object' || $id === 'cursor-is-over-object') {
            $type = $this->engine->typeName((string) ($c['parameters']['object'] ?? ''));
            $hits = $type === null ? [] : array_values(array_filter($this->candidates($type, $sol), fn (Instance $i): bool => Geometry::contains($i, $this->engine->mouseX, $this->engine->mouseY)));
            if ($type !== null && $hits !== []) {
                $sol[$type] = $hits;
            }

            return $hits !== [];
        }

        return $this->unknown('kondisi Mouse "'.$id.'"');
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     */
    private function objectCondition(string $type, string $id, array $c, array &$sol): bool
    {
        $inverted = ! empty($c['isInverted']);
        $candidates = $this->candidates($type, $sol);

        if ($id === 'on-collision-with-another-object') {
            return $this->collision($type, $c, $sol, $candidates, true, $inverted);
        }
        if ($id === 'is-overlapping-another-object') {
            return $this->collision($type, $c, $sol, $candidates, false, $inverted);
        }

        $picked = [];
        foreach ($candidates as $i) {
            $this->self = $i;
            $ok = match ($id) {
                'compare-x' => $this->compare($i->x, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'x-co-ordinate')),
                'compare-y' => $this->compare($i->y, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'y-co-ordinate')),
                'compare-width' => $this->compare($i->width, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'width')),
                'compare-height' => $this->compare($i->height, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'height')),
                'compare-opacity' => $this->compare($i->opacity * 100, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'opacity')),
                'compare-instance-variable' => $this->compare($i->vars[(string) ($c['parameters']['instance-variable'] ?? '')] ?? 0, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'value')),
                'compare-progress' => $this->compare($i->progress, (int) ($c['parameters']['comparison'] ?? 0), $this->value($c, 'value')),
                'is-visible' => $i->visible,
                'is-on-screen' => $this->onScreen($i),
                'is-outside-layout' => $this->outsideLayout($i),
                'is-on-floor' => (bool) ($i->behavior('platform')['state']['floor'] ?? false),
                'is-falling' => ! ($i->behavior('platform')['state']['floor'] ?? false) && ($i->behavior('platform')['state']['vy'] ?? 0) > 0,
                'is-jumping' => ($i->behavior('platform')['state']['vy'] ?? 0) < 0,
                'is-moving' => abs((float) ($i->behavior('platform')['state']['vx'] ?? 0)) > 1 || abs((float) ($i->behavior('eightdir')['state']['vx'] ?? 0)) > 1 || abs((float) ($i->behavior('eightdir')['state']['vy'] ?? 0)) > 1 || abs((float) ($i->behavior('car')['state']['speed'] ?? 0)) > 1,
                default => $this->unknown('kondisi objek "'.$id.'"'),
            };
            if ($ok xor $inverted) {
                $picked[] = $i;
            }
        }
        $this->self = null;
        if ($picked === []) {
            return false;
        }
        $sol[$type] = $picked;

        return true;
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, list<Instance>>  $sol
     * @param  list<Instance>  $candidates
     */
    private function collision(string $type, array $c, array &$sol, array $candidates, bool $onlyStarted, bool $inverted): bool
    {
        $other = $this->engine->typeName((string) ($c['parameters']['object'] ?? ''));
        if ($other === null) {
            return false;
        }
        $targets = $this->candidates($other, $sol);
        $left = [];
        $right = [];
        foreach ($candidates as $a) {
            $hit = false;
            foreach ($targets as $b) {
                if ($a === $b || ! $a->collisions || ! $b->collisions) {
                    continue;
                }
                if (! Geometry::overlaps($a, $b)) {
                    continue;
                }
                $pair = $a->uid.':'.$b->uid;
                $this->touchNow[$pair] = true;
                if ($onlyStarted && isset($this->touchPrev[$pair])) {
                    continue;
                }
                $hit = true;
                $right[spl_object_id($b)] = $b;
            }
            if ($hit) {
                $left[] = $a;
            }
        }

        if ($inverted) {
            $left = array_values(array_filter($candidates, static fn (Instance $a): bool => ! in_array($a, $left, true)));
            if ($left === []) {
                return false;
            }
            $sol[$type] = $left;

            return true;
        }
        if ($left === []) {
            return false;
        }
        $sol[$type] = $left;
        $sol[$other] = array_values($right);

        return true;
    }

    private function onScreen(Instance $i): bool
    {
        [$vl, $vt, $vr, $vb] = $this->engine->viewBounds();
        [$l, $t, $r, $b] = $i->bounds();

        return $r > $vl && $l < $vr && $b > $vt && $t < $vb;
    }

    private function outsideLayout(Instance $i): bool
    {
        [$l, $t, $r, $b] = $i->bounds();

        return $r < 0 || $l > $this->engine->layoutWidth || $b < 0 || $t > $this->engine->layoutHeight;
    }

    /**
     * @param  array<string, list<Instance>>  $sol
     * @return list<Instance>
     */
    private function candidates(string $type, array $sol): array
    {
        $list = $sol[$type] ?? $this->engine->alive($type);

        return array_values(array_filter($list, static fn (Instance $i): bool => ! $i->dead));
    }

    private function compare(mixed $a, int $op, mixed $b): bool
    {
        if ((is_string($a) && ! is_numeric($a)) || (is_string($b) && ! is_numeric($b))) {
            $equal = Expression::text($a) === Expression::text($b);

            return match ($op) {
                0 => $equal,
                1 => ! $equal,
                default => false,
            };
        }
        $x = Expression::number($a);
        $y = Expression::number($b);

        return match ($op) {
            0 => abs($x - $y) < 1e-9,
            1 => abs($x - $y) >= 1e-9,
            2 => $x < $y,
            3 => $x <= $y + 1e-9,
            4 => $x > $y,
            default => $x >= $y - 1e-9,
        };
    }

    private function unknown(string $what): bool
    {
        $this->engine->noteUnsupported($what);

        return false;
    }

    // --- Aksi -------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $actions
     * @param  array<string, list<Instance>>  $sol
     * @return array<string, list<Instance>>
     */
    private function runActions(array $actions, array $sol): array
    {
        foreach ($actions as $index => $action) {
            if (! is_array($action) || ! empty($action['disabled'])) {
                continue;
            }
            $this->spend();
            if (($action['id'] ?? '') === 'wait' && ($action['objectClass'] ?? '') === 'System') {
                $this->waits[] = [
                    'at' => $this->engine->time + max(0.0, Expression::number($this->value($action, 'seconds'))),
                    'actions' => array_slice($actions, $index + 1),
                    'sol' => $sol,
                ];

                return $sol;
            }
            $this->action($action, $sol);
        }

        return $sol;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, list<Instance>>  $sol
     */
    private function action(array $a, array &$sol): void
    {
        $id = (string) ($a['id'] ?? '');
        $class = (string) ($a['objectClass'] ?? '');

        if ($class === 'System') {
            $this->systemAction($id, $a, $sol);

            return;
        }
        $type = $this->engine->typeName($class);
        if ($type === null) {
            $this->engine->noteUnsupported('objek "'.$class.'"');

            return;
        }

        foreach ($this->candidates($type, $sol) as $instance) {
            if ($instance->dead && $id !== 'destroy') {
                continue;
            }
            $this->current[$type] = $instance;
            $this->self = $instance;
            $this->objectAction($id, $a, $instance, $sol);
        }
        unset($this->current[$type]);
        $this->self = null;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, list<Instance>>  $sol
     */
    private function systemAction(string $id, array $a, array &$sol): void
    {
        $vars = &$this->engine->vars;
        $name = (string) ($a['parameters']['variable'] ?? '');

        switch ($id) {
            case 'set-eventvar-value':
                $vars[$name] = $this->value($a, 'value');

                return;
            case 'add-to-eventvar':
                $vars[$name] = Expression::number($vars[$name] ?? 0) + Expression::number($this->value($a, 'value'));

                return;
            case 'subtract-from-eventvar':
                $vars[$name] = Expression::number($vars[$name] ?? 0) - Expression::number($this->value($a, 'value'));

                return;
            case 'set-boolean-eventvar':
                $raw = $a['parameters']['value'] ?? 'true';
                $vars[$name] = in_array($raw, [true, 1, '1', 'true', 'True'], true) ? 1 : 0;

                return;
            case 'toggle-boolean-eventvar':
                $vars[$name] = Expression::truthy($vars[$name] ?? 0) ? 0 : 1;

                return;
            case 'create-object':
                $typeName = (string) ($a['parameters']['object-to-create'] ?? '');
                $created = $this->engine->create(
                    $typeName,
                    Expression::text($this->value($a, 'layer')),
                    Expression::number($this->value($a, 'x')),
                    Expression::number($this->value($a, 'y')),
                );
                if ($created !== null) {
                    $sol[$created->type] = [$created];
                }

                return;
            case 'go-to-layout':
                $this->engine->changeLayout((string) ($a['parameters']['layout'] ?? ''));

                return;
            case 'restart-layout':
                $this->engine->restartLayout();

                return;
            case 'reset-global-variables':
                $this->engine->resetGlobals();

                return;
            case 'scroll-to-position':
                $this->engine->scrollTo(Expression::number($this->value($a, 'x')), Expression::number($this->value($a, 'y')));

                return;
            case 'scroll-to-object':
                $type = $this->engine->typeName((string) ($a['parameters']['object'] ?? ''));
                $target = $type === null ? null : ($this->candidates($type, $sol)[0] ?? null);
                if ($target !== null) {
                    $this->engine->scrollTo($target->x, $target->y);
                }

                return;
        }
        $this->engine->noteUnsupported('aksi System "'.$id.'"');
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, list<Instance>>  $sol
     */
    private function objectAction(string $id, array $a, Instance $i, array &$sol): void
    {
        $behaviorName = $a['behaviorType'] ?? null;
        if (is_string($behaviorName) && $behaviorName !== '') {
            $this->behaviorAction($id, $a, $i, $behaviorName);

            return;
        }

        $n = fn (string $key): float => Expression::number($this->value($a, $key));
        switch ($id) {
            case 'set-x':
                $i->x = $n('x');

                return;
            case 'set-y':
                $i->y = $n('y');

                return;
            case 'set-position':
                $i->x = $n('x');
                $i->y = $n('y');

                return;
            case 'set-angle':
                $i->angle = deg2rad($n('angle'));

                return;
            case 'rotate-clockwise':
                $i->angle += deg2rad($n('angle'));

                return;
            case 'rotate-counter-clockwise':
                $i->angle -= deg2rad($n('angle'));

                return;
            case 'set-angle-toward-position':
                $i->angle = atan2($n('y') - $i->y, $n('x') - $i->x);

                return;
            case 'set-width':
                $i->width = $n('width');

                return;
            case 'set-height':
                $i->height = $n('height');

                return;
            case 'set-size':
                $i->width = $n('width');
                $i->height = $n('height');

                return;
            case 'set-opacity':
                $i->opacity = max(0.0, min(1.0, $n('opacity') / 100));

                return;
            case 'set-visible':
                $raw = $a['parameters']['visibility'] ?? $a['parameters']['visible'] ?? 'visible';
                $i->visible = ! in_array($raw, ['invisible', 'hidden', 0, '0', false], true);

                return;
            case 'move-forward':
                $d = $n('distance');
                $i->x += cos($i->angle) * $d;
                $i->y += sin($i->angle) * $d;

                return;
            case 'move-at-angle':
                $d = $n('distance');
                $r = deg2rad($n('angle'));
                $i->x += cos($r) * $d;
                $i->y += sin($r) * $d;

                return;
            case 'set-text':
                $i->text = Expression::text($this->value($a, 'text'));

                return;
            case 'append-text':
                $i->text .= Expression::text($this->value($a, 'text'));

                return;
            case 'set-progress':
                $i->progress = max(0.0, min($i->maximum, $n('value')));

                return;
            case 'set-maximum':
                $i->maximum = $n('maximum');

                return;
            case 'destroy':
                $this->engine->destroy($i);

                return;
            case 'set-instvar-value':
            case 'add-to-instvar':
            case 'subtract-from-instvar':
                $var = (string) ($a['parameters']['instance-variable'] ?? '');
                $value = $this->value($a, 'value');
                $old = $i->vars[$var] ?? 0;
                $i->vars[$var] = match ($id) {
                    'set-instvar-value' => $value,
                    'add-to-instvar' => Expression::number($old) + Expression::number($value),
                    default => Expression::number($old) - Expression::number($value),
                };

                return;
            case 'spawn-another-object':
                $this->spawn($a, $i, $sol);

                return;
            case 'set-animation':
                $i->animation = Expression::text($this->value($a, 'animation'));

                return;
            case 'set-animation-frame':
            case 'set-animation-speed':
            case 'stop-animation':
            case 'start-animation':
            case 'set-mirrored':
            case 'set-flipped':
            case 'move-to-top':
            case 'move-to-bottom':
            case 'set-z-elevation':
            case 'set-effect-enabled':
                return;
        }
        $this->engine->noteUnsupported('aksi objek "'.$id.'"');
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, list<Instance>>  $sol
     */
    private function spawn(array $a, Instance $from, array &$sol): void
    {
        $typeName = (string) ($a['parameters']['object'] ?? '');
        $point = (int) floor(Expression::number($this->value($a, 'image-point')));
        $own = $this->engine->project['types'][$from->type]['points'] ?? [];
        [$x, $y] = $point > 0 && isset($own[$point - 1]) ? $from->toWorld((float) $own[$point - 1][0], (float) $own[$point - 1][1]) : [$from->x, $from->y];
        $created = $this->engine->create($typeName, Expression::text($this->value($a, 'layer')), $x, $y, $from->angle);
        if ($created !== null) {
            $sol[$created->type] = [$created];
        }
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private function behaviorAction(string $id, array $a, Instance $i, string $name): void
    {
        $behavior = null;
        foreach ($i->behaviors as $key => $candidate) {
            if (strcasecmp($key, $name) === 0 || strcasecmp($candidate['id'], $name) === 0) {
                $behavior = $key;

                break;
            }
        }
        if ($behavior === null) {
            return;
        }

        if ($id === 'set-enabled') {
            $state = (string) ($a['parameters']['state'] ?? $a['parameters']['enabled'] ?? 'enabled');
            $i->behaviors[$behavior]['enabled'] = ! in_array($state, ['disabled', 'disable', '0', 'false'], true);

            return;
        }
        if ($id === 'simulate-control') {
            $control = strtolower((string) ($a['parameters']['control'] ?? ''));
            $this->engine->simulate($i->uid, $control);

            return;
        }
        if ($id === 'set-speed' && strtolower($i->behaviors[$behavior]['id']) === 'bullet') {
            $speed = Expression::number($this->value($a, 'speed'));
            $i->behaviors[$behavior]['state']['speed'] = $speed;
            $i->behaviors[$behavior]['state']['vx'] = cos($i->angle) * $speed;
            $i->behaviors[$behavior]['state']['vy'] = sin($i->angle) * $speed;

            return;
        }
        if (str_starts_with($id, 'set-')) {
            $prop = substr($id, 4);
            $values = $a['parameters'] ?? [];
            if (is_array($values) && $values !== [] && array_key_exists($prop, $i->behaviors[$behavior]['props'])) {
                $i->behaviors[$behavior]['props'][$prop] = Expression::number($this->value($a, (string) array_key_first($values)));

                return;
            }
        }
        $this->engine->noteUnsupported('aksi perilaku "'.$id.'"');
    }

    // --- Rumus --------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $node
     */
    private function value(array $node, string $key): int|float|string
    {
        $raw = $node['parameters'][$key] ?? '0';
        if (is_bool($raw)) {
            return $raw ? 1 : 0;
        }
        if (is_int($raw) || is_float($raw)) {
            return $raw;
        }

        try {
            return Expression::evaluate((string) $raw, $this->engine);
        } catch (SimulationException $e) {
            $this->engine->noteUnsupported('rumus "'.(string) $raw.'"');

            return 0;
        }
    }

    /**
     * @param  list<int|float|string>|null  $args
     * @param  list<array{name: string, args: ?list<int|float|string>}>  $rest
     */
    public function resolve(string $name, ?array $args, array $rest): int|float|string
    {
        $lower = strtolower($name);

        if ($rest === []) {
            if ($args === null) {
                if (array_key_exists($name, $this->engine->vars)) {
                    return $this->engine->vars[$name];
                }
                foreach ($this->engine->vars as $known => $value) {
                    if (strcasecmp((string) $known, $name) === 0) {
                        return $value;
                    }
                }
            }

            return $this->system($lower, $args ?? []);
        }

        $property = strtolower($rest[0]['name']);
        if ($lower === 'mouse') {
            return match ($property) {
                'x' => $this->engine->mouseX,
                'y' => $this->engine->mouseY,
                default => 0,
            };
        }
        if ($lower === 'self') {
            return $this->self === null ? 0 : $this->property($this->self, $rest);
        }

        $type = $this->engine->typeName($name);
        if ($type === null) {
            return $this->engine->noteUnsupportedValue('objek "'.$name.'"');
        }
        if ($property === 'count') {
            return count($this->engine->alive($type));
        }

        $instance = $args !== null && $args !== [] ? ($this->engine->alive($type)[(int) $args[0]] ?? null) : ($this->current[$type] ?? $this->picked($type));

        return $instance === null ? 0 : $this->property($instance, $rest);
    }

    private function picked(string $type): ?Instance
    {
        return $this->engine->alive($type)[0] ?? null;
    }

    /**
     * @param  list<array{name: string, args: ?list<int|float|string>}>  $rest
     */
    private function property(Instance $i, array $rest): int|float|string
    {
        $name = $rest[0]['name'];
        switch (strtolower($name)) {
            case 'x':
                return $i->x;
            case 'y':
                return $i->y;
            case 'width':
                return $i->width;
            case 'height':
                return $i->height;
            case 'angle':
                return fmod(fmod($i->degrees(), 360) + 360, 360);
            case 'opacity':
                return $i->opacity * 100;
            case 'uid':
                return $i->uid;
            case 'text':
                return $i->text;
            case 'progress':
                return $i->progress;
            case 'maximum':
                return $i->maximum;
            case 'animationname':
                return $i->animation;
        }
        if (array_key_exists($name, $i->vars)) {
            return $i->vars[$name];
        }
        foreach ($i->vars as $var => $value) {
            if (strcasecmp((string) $var, $name) === 0) {
                return $value;
            }
        }
        foreach ($i->behaviors as $key => $behavior) {
            if (strcasecmp($key, $name) === 0 && isset($rest[1])) {
                return match (strtolower($rest[1]['name'])) {
                    'speed' => (float) ($behavior['state']['speed'] ?? hypot((float) ($behavior['state']['vx'] ?? 0), (float) ($behavior['state']['vy'] ?? 0))),
                    'vectorx' => (float) ($behavior['state']['vx'] ?? 0),
                    'vectory' => (float) ($behavior['state']['vy'] ?? 0),
                    default => 0,
                };
            }
        }

        return 0;
    }

    /**
     * @param  list<int|float|string>  $args
     */
    private function system(string $name, array $args): int|float|string
    {
        [$left, $top, $right, $bottom] = $this->engine->viewBounds();

        return match ($name) {
            'layoutwidth' => $this->engine->layoutWidth,
            'layoutheight' => $this->engine->layoutHeight,
            'scrollx' => $this->engine->scrollX,
            'scrolly' => $this->engine->scrollY,
            'viewportleft' => $left,
            'viewporttop' => $top,
            'viewportright' => $right,
            'viewportbottom' => $bottom,
            'viewportwidth', 'windowwidth' => (float) $this->engine->viewport()[0],
            'viewportheight', 'windowheight' => (float) $this->engine->viewport()[1],
            'timedelta', 'dt' => Engine::DT,
            'time' => $this->engine->time,
            'tickcount' => $this->engine->tickCount,
            'loopindex' => $this->loopIndex,
            'true' => 1,
            'false' => 0,
            default => $this->engine->noteUnsupportedValue('nama "'.$name.'"'),
        };
    }
}
