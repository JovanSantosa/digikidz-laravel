<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use RuntimeException;

/**
 * Menilai event sheet Construct 3 dengan menjalankannya pada skenario uji dan
 * membandingkan nilai variabel global di akhir skenario.
 *
 * Yang disimulasikan: variabel global, pemicu "Start of layout" dan "On key pressed",
 * kondisi Compare variable / Compare two values / Repeat / Else / Every tick, serta aksi
 * Set, Add dan Subtract pada variabel. Aksi dan kondisi lain tidak mengubah variabel.
 */
final class ConstructJudge
{
    private const MAX_OPERATIONS = 20000;

    private const MAX_REPEAT = 5000;

    /** @var array<string, int|float|string> */
    private array $vars = [];

    private int $operations = 0;

    /** @var array<string, true> */
    private array $unsupported = [];

    /**
     * @param  list<array<string, mixed>>  $sheets
     * @param  list<array{keys: list<int>, expect: array<string, int|float>}>  $scenarios
     * @return array{ok: bool, note?: string}
     */
    public function assess(array $sheets, array $scenarios): array
    {
        if ($sheets === []) {
            return ['ok' => false, 'note' => 'Event sheet tidak ditemukan di proyek ini.'];
        }

        $this->unsupported = [];

        try {
            foreach ($scenarios as $scenario) {
                $vars = $this->run($sheets, $scenario['keys']);
                foreach ($scenario['expect'] as $name => $want) {
                    if (! array_key_exists($name, $vars) || ! $this->same($vars[$name], $want)) {
                        return $this->failure();
                    }
                }
            }
        } catch (RuntimeException) {
            return $this->failure();
        }

        return ['ok' => true];
    }

    /**
     * Menjalankan layout sekali lalu menekan tombol satu per satu.
     *
     * @param  list<array<string, mixed>>  $sheets
     * @param  list<int>  $keys
     * @return array<string, int|float|string>
     */
    public function run(array $sheets, array $keys): array
    {
        $this->vars = [];
        $this->operations = 0;

        foreach ($sheets as $sheet) {
            $this->declareVariables($sheet['events'] ?? []);
        }

        $this->fire($sheets, ['type' => 'start']);
        foreach ($keys as $key) {
            $this->fire($sheets, ['type' => 'key', 'key' => $key]);
        }

        return $this->vars;
    }

    /**
     * @return array{ok: false, note?: string}
     */
    private function failure(): array
    {
        if ($this->unsupported === []) {
            return ['ok' => false];
        }

        return ['ok' => false, 'note' => 'Penilai belum mendukung kondisi: '.implode(', ', array_keys($this->unsupported)).'.'];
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
                $this->vars[$event['name']] = $this->initialValue($event);
            } elseif ($type === 'group' && is_array($event['children'] ?? null)) {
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
        if (($variable['type'] ?? 'number') === 'number') {
            return is_numeric($raw) ? $raw + 0 : 0;
        }

        return (string) $raw;
    }

    /**
     * Satu langkah simulasi: pemicu dijalankan lebih dulu, lalu satu tick untuk event tanpa pemicu.
     *
     * @param  list<array<string, mixed>>  $sheets
     * @param  array{type: string, key?: int}  $trigger
     */
    private function fire(array $sheets, array $trigger): void
    {
        foreach (['trigger', 'tick'] as $phase) {
            foreach ($sheets as $sheet) {
                $this->runEvents($sheet['events'] ?? [], $phase, $trigger, false);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $events
     * @param  array{type: string, key?: int}  $trigger
     */
    private function runEvents(array $events, string $phase, array $trigger, bool $nested): void
    {
        $previousMet = null;

        foreach ($events as $event) {
            if (! is_array($event) || ! empty($event['disabled'])) {
                continue;
            }

            $type = $event['eventType'] ?? '';
            if ($type === 'group') {
                if (($event['isActiveOnStart'] ?? true) !== false && is_array($event['children'] ?? null)) {
                    $this->runEvents($event['children'], $phase, $trigger, $nested);
                }

                continue;
            }
            if ($type !== 'block') {
                continue;
            }

            $conditions = is_array($event['conditions'] ?? null) ? $event['conditions'] : [];
            if (! $nested && ($phase === 'trigger') !== $this->hasTrigger($conditions)) {
                continue;
            }

            [$met, $loops, $isElse] = $this->evaluate($event, $conditions, $trigger, $previousMet);
            $previousMet = $isElse && $previousMet !== false ? true : $met;

            for ($i = 0; $met && $i < $loops; $i++) {
                $this->tick();
                foreach (is_array($event['actions'] ?? null) ? $event['actions'] : [] as $action) {
                    if (is_array($action)) {
                        $this->apply($action);
                    }
                }
                if (is_array($event['children'] ?? null)) {
                    $this->runEvents($event['children'], $phase, $trigger, true);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<int, mixed>  $conditions
     * @param  array{type: string, key?: int}  $trigger
     * @return array{bool, int, bool} apakah terpenuhi, jumlah pengulangan, apakah memakai Else
     */
    private function evaluate(array $event, array $conditions, array $trigger, ?bool $previousMet): array
    {
        $orBlock = ! empty($event['isOrBlock']);
        $loops = 1;
        $isElse = false;
        $results = [];

        foreach ($conditions as $condition) {
            if (! is_array($condition)) {
                continue;
            }
            $id = (string) ($condition['id'] ?? '');
            $parameters = is_array($condition['parameters'] ?? null) ? $condition['parameters'] : [];

            if ($id === 'else') {
                $isElse = true;
                $results[] = $previousMet === false;

                continue;
            }
            if ($id === 'repeat') {
                $loops = (int) max(0, min(self::MAX_REPEAT, floor($this->number($this->expression((string) ($parameters['count'] ?? '0'))))));
                $results[] = $loops > 0;

                continue;
            }

            $met = $this->condition($id, $parameters, $trigger);
            $results[] = ! empty($condition['isInverted']) ? ! $met : $met;
        }

        if ($results === []) {
            return [true, $loops, $isElse];
        }

        $met = $orBlock ? in_array(true, $results, true) : ! in_array(false, $results, true);

        return [$met, $loops, $isElse];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  array{type: string, key?: int}  $trigger
     */
    private function condition(string $id, array $parameters, array $trigger): bool
    {
        $this->tick();

        switch ($id) {
            case 'on-start-of-layout':
                return $trigger['type'] === 'start';
            case 'on-key-pressed':
                return $trigger['type'] === 'key'
                    && is_numeric($parameters['key'] ?? null)
                    && (int) $parameters['key'] === $trigger['key'];
            case 'every-tick':
                return true;
            case 'compare-eventvar':
                $name = (string) ($parameters['variable'] ?? '');
                if (! array_key_exists($name, $this->vars)) {
                    return false;
                }

                return $this->compare($this->vars[$name], (int) ($parameters['comparison'] ?? 0), $this->expression((string) ($parameters['value'] ?? '0')));
            case 'compare-two-values':
                return $this->compare(
                    $this->expression((string) ($parameters['first-value'] ?? '0')),
                    (int) ($parameters['comparison'] ?? 0),
                    $this->expression((string) ($parameters['second-value'] ?? '0')),
                );
            default:
                $this->unsupported[$id] = true;

                return false;
        }
    }

    /**
     * @param  array<int, mixed>  $conditions
     */
    private function hasTrigger(array $conditions): bool
    {
        foreach ($conditions as $condition) {
            if (is_array($condition) && in_array($condition['id'] ?? null, ['on-start-of-layout', 'on-key-pressed'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function apply(array $action): void
    {
        $parameters = is_array($action['parameters'] ?? null) ? $action['parameters'] : [];
        $name = (string) ($parameters['variable'] ?? '');
        $id = (string) ($action['id'] ?? '');

        if (! in_array($id, ['set-eventvar-value', 'add-to-eventvar', 'subtract-from-eventvar'], true)
            || ! array_key_exists($name, $this->vars)) {
            return;
        }

        $value = $this->expression((string) ($parameters['value'] ?? '0'));
        $this->vars[$name] = match ($id) {
            'set-eventvar-value' => $value,
            'add-to-eventvar' => $this->number($this->vars[$name]) + $this->number($value),
            default => $this->number($this->vars[$name]) - $this->number($value),
        };
    }

    private function compare(int|float|string $left, int $comparison, int|float|string $right): bool
    {
        if (is_string($left) !== is_string($right)) {
            $left = $this->number($left);
            $right = $this->number($right);
        }

        return match ($comparison) {
            0 => $left == $right,
            1 => $left != $right,
            2 => $left < $right,
            3 => $left <= $right,
            4 => $left > $right,
            5 => $left >= $right,
            default => false,
        };
    }

    private function same(int|float|string $actual, int|float $expected): bool
    {
        return is_numeric($actual) && abs((float) $actual - (float) $expected) < 1e-9;
    }

    private function number(int|float|string $value): int|float
    {
        return is_numeric($value) ? $value + 0 : 0;
    }

    private function tick(): void
    {
        if (++$this->operations > self::MAX_OPERATIONS) {
            throw new RuntimeException('Terlalu banyak langkah.');
        }
    }

    /**
     * Mengevaluasi ekspresi Construct sederhana: angka, teks, variabel, + - * / % dan fungsi dasar.
     */
    private function expression(string $source): int|float|string
    {
        $found = preg_match_all('/\s*(?:(\d+(?:\.\d+)?)|"((?:[^"\\\\]|\\\\.)*)"|([A-Za-z_][A-Za-z0-9_]*)|(\S))/u', $source, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        if ($found === false) {
            throw new RuntimeException('Ekspresi tidak terbaca.');
        }

        $stream = [];
        foreach ($matches as $m) {
            if ($m[1] !== null) {
                $stream[] = ['num', $m[1] + 0];
            } elseif ($m[2] !== null) {
                $stream[] = ['str', stripcslashes($m[2])];
            } elseif ($m[3] !== null) {
                $stream[] = ['id', $m[3]];
            } elseif ($m[4] !== null) {
                $stream[] = ['op', $m[4]];
            }
        }

        $position = 0;
        $value = $this->parseSum($stream, $position);
        if ($position !== count($stream)) {
            throw new RuntimeException('Ekspresi tidak didukung.');
        }

        return $value;
    }

    /**
     * @param  list<array{string, int|float|string}>  $stream
     */
    private function parseSum(array $stream, int &$position): int|float|string
    {
        $value = $this->parseProduct($stream, $position);
        while (($stream[$position][0] ?? null) === 'op' && in_array($stream[$position][1], ['+', '-'], true)) {
            $op = $stream[$position++][1];
            $right = $this->parseProduct($stream, $position);
            $value = $op === '+' ? $this->number($value) + $this->number($right) : $this->number($value) - $this->number($right);
        }

        return $value;
    }

    /**
     * @param  list<array{string, int|float|string}>  $stream
     */
    private function parseProduct(array $stream, int &$position): int|float|string
    {
        $value = $this->parseUnary($stream, $position);
        while (($stream[$position][0] ?? null) === 'op' && in_array($stream[$position][1], ['*', '/', '%'], true)) {
            $op = $stream[$position++][1];
            $right = $this->number($this->parseUnary($stream, $position));
            $left = $this->number($value);
            if (($op === '/' || $op === '%') && $right == 0) {
                throw new RuntimeException('Pembagian dengan nol.');
            }
            $value = match ($op) {
                '*' => $left * $right,
                '/' => $left / $right,
                default => fmod((float) $left, (float) $right),
            };
        }

        return $value;
    }

    /**
     * @param  list<array{string, int|float|string}>  $stream
     */
    private function parseUnary(array $stream, int &$position): int|float|string
    {
        $token = $stream[$position] ?? null;
        if ($token === null) {
            throw new RuntimeException('Ekspresi tidak lengkap.');
        }

        if ($token[0] === 'op' && $token[1] === '-') {
            $position++;

            return -$this->number($this->parseUnary($stream, $position));
        }
        if ($token[0] === 'op' && $token[1] === '(') {
            $position++;
            $value = $this->parseSum($stream, $position);
            $this->expect($stream, $position, ')');

            return $value;
        }
        if ($token[0] === 'num' || $token[0] === 'str') {
            $position++;

            return $token[1];
        }
        if ($token[0] === 'id') {
            $position++;
            $name = (string) $token[1];
            if (($stream[$position][0] ?? null) === 'op' && ($stream[$position][1] ?? null) === '(') {
                $position++;
                $args = [];
                if (! (($stream[$position][0] ?? null) === 'op' && ($stream[$position][1] ?? null) === ')')) {
                    do {
                        $args[] = $this->number($this->parseSum($stream, $position));
                        $more = ($stream[$position][0] ?? null) === 'op' && ($stream[$position][1] ?? null) === ',';
                        if ($more) {
                            $position++;
                        }
                    } while ($more);
                }
                $this->expect($stream, $position, ')');

                return $this->callFunction($name, $args);
            }
            if (! array_key_exists($name, $this->vars)) {
                throw new RuntimeException('Variabel tidak dikenal.');
            }

            return $this->vars[$name];
        }

        throw new RuntimeException('Ekspresi tidak didukung.');
    }

    /**
     * @param  list<array{string, int|float|string}>  $stream
     */
    private function expect(array $stream, int &$position, string $symbol): void
    {
        if (($stream[$position][0] ?? null) !== 'op' || ($stream[$position][1] ?? null) !== $symbol) {
            throw new RuntimeException('Ekspresi tidak lengkap.');
        }
        $position++;
    }

    /**
     * @param  list<int|float>  $args
     */
    private function callFunction(string $name, array $args): int|float
    {
        return match (strtolower($name)) {
            'abs' => abs($args[0] ?? 0),
            'floor' => floor($args[0] ?? 0),
            'ceil' => ceil($args[0] ?? 0),
            'round' => round($args[0] ?? 0),
            'int' => (int) ($args[0] ?? 0),
            'min' => $args === [] ? 0 : min($args),
            'max' => $args === [] ? 0 : max($args),
            default => throw new RuntimeException('Fungsi tidak didukung.'),
        };
    }
}
