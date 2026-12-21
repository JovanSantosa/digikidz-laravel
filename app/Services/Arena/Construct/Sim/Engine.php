<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Mesin tiruan Construct 3: memuat layout dari proyek peserta, menjalankan event sheet, perilaku,
 * input keyboard dan mouse pada 60 tick per detik, lalu membiarkan penilai membaca hasilnya.
 */
final class Engine implements ExpressionHost
{
    public const DT = 1 / 60;

    private const MAX_INSTANCES = 3000;

    public string $layoutName = '';

    public float $layoutWidth = 0;

    public float $layoutHeight = 0;

    public float $scrollX = 0;

    public float $scrollY = 0;

    public float $time = 0;

    public int $tickCount = 0;

    public float $mouseX = 0;

    public float $mouseY = 0;

    /** @var array<string, int|float|string> */
    public array $vars = [];

    /** @var array<string, array<string, mixed>> */
    public array $variableDefinitions = [];

    /** @var array<string, true> */
    public array $unsupported = [];

    /** @var list<Instance> */
    private array $instances = [];

    private int $nextUid = 1;

    /** @var array<int, bool> */
    private array $keys = [];

    /** @var array<int, bool> */
    private array $justPressed = [];

    /** @var array<string, bool> */
    private array $simulated = [];

    private ?string $pendingLayout = null;

    private int $seed = 12345;

    /** @var array<string, array<string, mixed>> */
    private array $templates = [];

    private readonly EventRunner $runner;

    /**
     * @param  array{viewport: array{int, int}, types: array<string, array<string, mixed>>, layouts: array<string, array<string, mixed>>, sheets: array<string, array<string, mixed>>}  $project
     */
    public function __construct(public readonly array $project)
    {
        $this->runner = new EventRunner($this);
        foreach ($project['sheets'] as $sheet) {
            $this->declareVariables($sheet['events'] ?? []);
        }
    }

    /**
     * @param  array<int, mixed>  $events
     */
    private function declareVariables(array $events): void
    {
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }
            $type = $event['eventType'] ?? '';
            if ($type === 'variable' && is_string($event['name'] ?? null)) {
                $this->variableDefinitions[$event['name']] = $event;
                $this->vars[$event['name']] = $this->initialValue($event);
            } elseif (is_array($event['children'] ?? null)) {
                $this->declareVariables($event['children']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $variable
     */
    private function initialValue(array $variable): int|float|string
    {
        $raw = $variable['initialValue'] ?? '0';
        $kind = $variable['type'] ?? 'number';
        if ($kind === 'string') {
            return (string) $raw;
        }
        if ($kind === 'boolean') {
            return $raw === true || $raw === 'true' || $raw === '1' ? 1 : 0;
        }

        return is_numeric($raw) ? $raw + 0 : 0;
    }

    public function resetGlobals(): void
    {
        foreach ($this->variableDefinitions as $name => $definition) {
            if (empty($definition['isStatic'])) {
                $this->vars[$name] = $this->initialValue($definition);
            }
        }
    }

    public function startLayout(string $name): void
    {
        $layout = $this->project['layouts'][$name] ?? null;
        if ($layout === null) {
            throw new SimulationException('Layout "'.$name.'" tidak ada.');
        }

        $this->layoutName = $name;
        $this->layoutWidth = (float) $layout['width'];
        $this->layoutHeight = (float) $layout['height'];
        $this->instances = [];
        $this->templates = [];
        $this->pendingLayout = null;
        $this->scrollX = $this->project['viewport'][0] / 2;
        $this->scrollY = $this->project['viewport'][1] / 2;
        $this->runner->reset($layout['sheet'] ?? null);

        $ordered = [$layout] + $this->project['layouts'];
        foreach ($ordered as $other) {
            foreach ($other['layers'] as $layer) {
                foreach ($layer['instances'] as $json) {
                    if (is_string($json['type'] ?? null)) {
                        $this->templates[$json['type']] ??= $json + ['__layer' => $layer['name']];
                    }
                }
            }
        }
        foreach ($layout['layers'] as $layer) {
            foreach ($layer['instances'] as $json) {
                $instance = $this->build($json, $layer['name']);
                if ($instance !== null) {
                    $this->instances[] = $instance;
                }
            }
        }

        $this->runner->start();
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function build(array $json, string $layer): ?Instance
    {
        $typeName = $json['type'] ?? null;
        $type = is_string($typeName) ? ($this->project['types'][$typeName] ?? null) : null;
        if ($type === null) {
            return null;
        }
        $world = $json['world'] ?? [];
        $properties = is_array($json['properties'] ?? null) ? $json['properties'] : [];

        $instance = new Instance(
            $this->nextUid++,
            $typeName,
            (string) $type['plugin'],
            $layer,
            (float) ($world['x'] ?? 0),
            (float) ($world['y'] ?? 0),
            (float) ($world['width'] ?? $type['frame'][0] ?? 0),
            (float) ($world['height'] ?? $type['frame'][1] ?? 0),
            (float) ($world['originX'] ?? $type['origin'][0] ?? 0.5),
            (float) ($world['originY'] ?? $type['origin'][1] ?? 0.5),
        );
        $instance->angle = (float) ($world['angle'] ?? 0);
        $instance->opacity = is_array($world['color'] ?? null) ? (float) ($world['color'][3] ?? 1) : 1.0;
        $instance->visible = (bool) ($properties['initially-visible'] ?? true);
        $instance->collisions = (bool) ($properties['enable-collisions'] ?? true);
        $instance->text = (string) ($properties['text'] ?? '');
        $instance->animation = (string) ($properties['initial-animation'] ?? '');
        $instance->progress = (float) ($properties['value'] ?? 0);
        $instance->maximum = (float) ($properties['maximum'] ?? 100);

        foreach ($type['instVars'] as $variable) {
            $given = $json['instanceVariables'][$variable['name']] ?? $variable['initial'];
            $instance->vars[$variable['name']] = is_numeric($given) ? $given + 0 : (string) $given;
        }

        foreach ($type['behaviors'] as $behavior) {
            $given = $json['behaviors'][$behavior['name']]['properties'] ?? [];
            $props = array_replace(Behaviors::defaults($behavior['id']), is_array($given) ? $given : []);
            $instance->behaviors[$behavior['name']] = [
                'id' => $behavior['id'],
                'enabled' => (bool) ($props['enabled'] ?? true),
                'props' => $props,
                'state' => [],
            ];
        }

        return $instance;
    }

    public function create(string $typeName, string $layerName, float $x, float $y, ?float $angle = null): ?Instance
    {
        $resolved = $this->typeName($typeName);
        $template = $resolved === null ? null : ($this->templates[$resolved] ?? null);
        if ($resolved === null || $template === null || count($this->instances) >= self::MAX_INSTANCES) {
            return null;
        }

        $layer = $this->layerName($layerName);
        if ($layer === null) {
            $this->unsupported['layer "'.$layerName.'" tidak ada di layout ini'] = true;

            return null;
        }

        $instance = $this->build($template, $layer);
        if ($instance === null) {
            return null;
        }
        $instance->x = $x;
        $instance->y = $y;
        if ($angle !== null) {
            $instance->angle = $angle;
        }
        $this->instances[] = $instance;

        return $instance;
    }

    private function layerName(string $wanted): ?string
    {
        foreach ($this->project['layouts'][$this->layoutName]['layers'] ?? [] as $layer) {
            if (strcasecmp((string) $layer['name'], $wanted) === 0) {
                return (string) $layer['name'];
            }
        }

        return null;
    }

    public function typeName(string $name): ?string
    {
        if (isset($this->project['types'][$name])) {
            return $name;
        }
        foreach (array_keys($this->project['types']) as $known) {
            if (strcasecmp((string) $known, $name) === 0) {
                return (string) $known;
            }
        }

        return null;
    }

    /**
     * @return list<Instance>
     */
    public function alive(?string $type = null): array
    {
        $result = [];
        foreach ($this->instances as $instance) {
            if (! $instance->dead && ($type === null || $instance->type === $type)) {
                $result[] = $instance;
            }
        }

        return $result;
    }

    public function count(string $type): int
    {
        return count($this->alive($this->typeName($type) ?? $type));
    }

    public function first(string $type): ?Instance
    {
        return $this->alive($this->typeName($type) ?? $type)[0] ?? null;
    }

    public function destroy(Instance $instance): void
    {
        $instance->dead = true;
    }

    public function changeLayout(string $name): void
    {
        $this->pendingLayout = $name;
    }

    public function restartLayout(): void
    {
        $this->pendingLayout = $this->layoutName;
    }

    /**
     * @return array{int, int}
     */
    public function viewport(): array
    {
        return $this->project['viewport'];
    }

    public function scrollTo(float $x, float $y): void
    {
        [$vw, $vh] = $this->viewport();
        $this->scrollX = $x;
        $this->scrollY = $y;
        if (! ($this->project['layouts'][$this->layoutName]['unbounded'] ?? false)) {
            $this->scrollX = max($vw / 2, min($this->layoutWidth - $vw / 2, $x));
            $this->scrollY = max($vh / 2, min($this->layoutHeight - $vh / 2, $y));
            if ($this->layoutWidth < $vw) {
                $this->scrollX = $vw / 2;
            }
            if ($this->layoutHeight < $vh) {
                $this->scrollY = $vh / 2;
            }
        }
    }

    /**
     * @return array{float, float, float, float} kiri, atas, kanan, bawah layar yang terlihat
     */
    public function viewBounds(): array
    {
        [$vw, $vh] = $this->viewport();

        return [$this->scrollX - $vw / 2, $this->scrollY - $vh / 2, $this->scrollX + $vw / 2, $this->scrollY + $vh / 2];
    }

    // --- Input -----------------------------------------------------------------------------

    public function keyDown(int $key): bool
    {
        return $this->keys[$key] ?? false;
    }

    public function keyJustPressed(int $key): bool
    {
        return $this->justPressed[$key] ?? false;
    }

    public function press(int $key): void
    {
        if (! ($this->keys[$key] ?? false)) {
            $this->keys[$key] = true;
            $this->justPressed[$key] = true;
            $this->runner->trigger('on-key-pressed', ['key' => $key]);
        }
    }

    public function release(int $key): void
    {
        if ($this->keys[$key] ?? false) {
            $this->keys[$key] = false;
            $this->runner->trigger('on-key-released', ['key' => $key]);
        }
    }

    public function moveMouse(float $x, float $y): void
    {
        $this->mouseX = $x;
        $this->mouseY = $y;
    }

    public function click(float $x, float $y): void
    {
        $this->moveMouse($x, $y);
        $this->runner->trigger('on-click', ['x' => $x, 'y' => $y]);
        $this->runner->trigger('on-object-clicked', ['x' => $x, 'y' => $y]);
    }

    public function simulate(int $uid, string $control): void
    {
        $this->simulated[$uid.':'.$control] = true;
    }

    public function simulated(int $uid, string $control): bool
    {
        return $this->simulated[$uid.':'.$control] ?? false;
    }

    public function clearSimulatedControls(): void
    {
        $this->simulated = [];
    }

    // --- Waktu -----------------------------------------------------------------------------

    public function tick(): void
    {
        $this->runner->tick();
        Behaviors::step($this, self::DT);
        $this->runner->finishTick();
        $this->instances = array_values(array_filter($this->instances, static fn (Instance $i): bool => ! $i->dead));
        $this->justPressed = [];
        $this->time += self::DT;
        $this->tickCount++;

        if ($this->pendingLayout !== null) {
            $next = $this->pendingLayout;
            $this->pendingLayout = null;
            $this->startLayout($next);
        }
    }

    public function seconds(float $seconds): void
    {
        $ticks = (int) round($seconds * 60);
        for ($i = 0; $i < $ticks; $i++) {
            $this->tick();
        }
    }

    // --- Rumus -----------------------------------------------------------------------------

    public function random(float $low, float $high): float
    {
        $this->seed = ($this->seed * 1103515245 + 12345) & 0x7FFFFFFF;

        return $low + ($this->seed / 0x7FFFFFFF) * ($high - $low);
    }

    public function randomIndex(int $count): int
    {
        return min($count - 1, (int) floor($this->random(0, 1) * $count));
    }

    public function resolve(string $name, ?array $args, array $rest): int|float|string
    {
        return $this->runner->resolve($name, $args, $rest);
    }

    public function noteUnsupported(string $what): void
    {
        $this->unsupported[$what] = true;
    }

    public function noteUnsupportedValue(string $what): int
    {
        $this->unsupported[$what] = true;

        return 0;
    }
}
