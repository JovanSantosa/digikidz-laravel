<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Penghitung rumus Construct 3 (parameter aksi dan kondisi berupa teks, misalnya "Timer - 1" atau
 * "angle(Mouse.X, Mouse.Y, cannon.X, cannon.Y)"). Nama objek, variabel, dan nilai sistem dijawab oleh host.
 */
final class Expression
{
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];

    public static function evaluate(string $source, ExpressionHost $host): int|float|string
    {
        $key = trim($source);
        if ($key === '') {
            return 0;
        }

        $ast = self::$cache[$key] ??= (new self($key))->parseAll();

        return self::run($ast, $host);
    }

    /** @var list<array{string, mixed}> */
    private array $tokens = [];

    private int $position = 0;

    private function __construct(private readonly string $source)
    {
        $this->tokenize();
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAll(): array
    {
        $node = $this->ternary();
        if ($this->position < count($this->tokens)) {
            throw new SimulationException('Rumus tidak dapat dibaca: '.$this->source);
        }

        return $node;
    }

    private function tokenize(): void
    {
        $s = $this->source;
        $n = strlen($s);
        $i = 0;
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;

                continue;
            }
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $n && ctype_digit($s[$i + 1]))) {
                $start = $i;
                while ($i < $n && (ctype_digit($s[$i]) || $s[$i] === '.')) {
                    $i++;
                }
                if ($i < $n && ($s[$i] === 'e' || $s[$i] === 'E') && $i + 1 < $n && (ctype_digit($s[$i + 1]) || (($s[$i + 1] === '-' || $s[$i + 1] === '+') && $i + 2 < $n && ctype_digit($s[$i + 2])))) {
                    $i += 2;
                    while ($i < $n && ctype_digit($s[$i])) {
                        $i++;
                    }
                }
                $this->tokens[] = ['num', (float) substr($s, $start, $i - $start)];

                continue;
            }
            if ($c === '"') {
                $i++;
                $text = '';
                while ($i < $n && $s[$i] !== '"') {
                    if ($s[$i] === '\\' && $i + 1 < $n) {
                        $i++;
                        $text .= match ($s[$i]) {
                            'n' => "\n",
                            't' => "\t",
                            default => $s[$i],
                        };
                    } else {
                        $text .= $s[$i];
                    }
                    $i++;
                }
                if ($i >= $n) {
                    throw new SimulationException('Teks dalam rumus belum ditutup: '.$this->source);
                }
                $i++;
                $this->tokens[] = ['str', $text];

                continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                $start = $i;
                while ($i < $n && (ctype_alnum($s[$i]) || $s[$i] === '_')) {
                    $i++;
                }
                $this->tokens[] = ['id', substr($s, $start, $i - $start)];

                continue;
            }
            $two = substr($s, $i, 2);
            if (in_array($two, ['&&', '||', '==', '!=', '<>', '<=', '>='], true)) {
                $this->tokens[] = ['op', $two];
                $i += 2;

                continue;
            }
            if (str_contains('+-*/%^&!?:(),.<>=', $c)) {
                $this->tokens[] = ['op', $c];
                $i++;

                continue;
            }

            throw new SimulationException('Karakter tidak dikenal dalam rumus: '.$c);
        }
    }

    private function peekOp(string ...$ops): ?string
    {
        $t = $this->tokens[$this->position] ?? null;
        if ($t !== null && $t[0] === 'op' && in_array($t[1], $ops, true)) {
            return $t[1];
        }

        return null;
    }

    private function peekWord(string ...$words): ?string
    {
        $t = $this->tokens[$this->position] ?? null;
        if ($t !== null && $t[0] === 'id' && in_array(strtolower((string) $t[1]), $words, true)) {
            return strtolower((string) $t[1]);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function ternary(): array
    {
        $cond = $this->orExpr();
        if ($this->peekOp('?') !== null) {
            $this->position++;
            $a = $this->ternary();
            if ($this->peekOp(':') === null) {
                throw new SimulationException('Tanda ":" hilang dalam rumus.');
            }
            $this->position++;
            $b = $this->ternary();

            return ['k' => 'cond', 'c' => $cond, 'a' => $a, 'b' => $b];
        }

        return $cond;
    }

    /**
     * @return array<string, mixed>
     */
    private function orExpr(): array
    {
        $left = $this->andExpr();
        while ($this->peekOp('||') !== null || $this->peekWord('or') !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => '||', 'l' => $left, 'r' => $this->andExpr()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function andExpr(): array
    {
        $left = $this->equality();
        while ($this->peekOp('&&') !== null || $this->peekWord('and') !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => '&&', 'l' => $left, 'r' => $this->equality()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function equality(): array
    {
        $left = $this->relational();
        while (($op = $this->peekOp('=', '==', '!=', '<>')) !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => $op === '==' ? '=' : ($op === '<>' ? '!=' : $op), 'l' => $left, 'r' => $this->relational()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function relational(): array
    {
        $left = $this->concat();
        while (($op = $this->peekOp('<', '<=', '>', '>=')) !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => $op, 'l' => $left, 'r' => $this->concat()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function concat(): array
    {
        $left = $this->additive();
        while ($this->peekOp('&') !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => '&', 'l' => $left, 'r' => $this->additive()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function additive(): array
    {
        $left = $this->multiplicative();
        while (($op = $this->peekOp('+', '-')) !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => $op, 'l' => $left, 'r' => $this->multiplicative()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function multiplicative(): array
    {
        $left = $this->unary();
        while (($op = $this->peekOp('*', '/', '%')) !== null) {
            $this->position++;
            $left = ['k' => 'bin', 'op' => $op, 'l' => $left, 'r' => $this->unary()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function unary(): array
    {
        if (($op = $this->peekOp('-', '+', '!')) !== null) {
            $this->position++;

            return ['k' => 'un', 'op' => $op, 'v' => $this->unary()];
        }

        return $this->power();
    }

    /**
     * @return array<string, mixed>
     */
    private function power(): array
    {
        $base = $this->primary();
        if ($this->peekOp('^') !== null) {
            $this->position++;

            return ['k' => 'bin', 'op' => '^', 'l' => $base, 'r' => $this->unary()];
        }

        return $base;
    }

    /**
     * @return array<string, mixed>
     */
    private function primary(): array
    {
        $t = $this->tokens[$this->position] ?? null;
        if ($t === null) {
            throw new SimulationException('Rumus belum lengkap: '.$this->source);
        }

        if ($t[0] === 'num' || $t[0] === 'str') {
            $this->position++;

            return ['k' => 'lit', 'v' => $t[1]];
        }

        if ($t[0] === 'op' && $t[1] === '(') {
            $this->position++;
            $inner = $this->ternary();
            if ($this->peekOp(')') === null) {
                throw new SimulationException('Tanda kurung rumus tidak seimbang.');
            }
            $this->position++;

            return $inner;
        }

        if ($t[0] === 'id') {
            $parts = [];
            while (true) {
                $name = $this->tokens[$this->position] ?? null;
                if ($name === null || $name[0] !== 'id') {
                    throw new SimulationException('Nama hilang dalam rumus: '.$this->source);
                }
                $this->position++;
                $args = null;
                if ($this->peekOp('(') !== null) {
                    $this->position++;
                    $args = [];
                    if ($this->peekOp(')') === null) {
                        do {
                            $args[] = $this->ternary();
                            $more = $this->peekOp(',') !== null;
                            if ($more) {
                                $this->position++;
                            }
                        } while ($more);
                    }
                    if ($this->peekOp(')') === null) {
                        throw new SimulationException('Tanda kurung rumus tidak seimbang.');
                    }
                    $this->position++;
                }
                $parts[] = ['name' => (string) $name[1], 'args' => $args];
                if ($this->peekOp('.') !== null) {
                    $this->position++;

                    continue;
                }
                break;
            }

            return ['k' => 'ref', 'parts' => $parts];
        }

        throw new SimulationException('Rumus tidak dapat dibaca: '.$this->source);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function run(array $node, ExpressionHost $host): int|float|string
    {
        switch ($node['k']) {
            case 'lit':
                return $node['v'];
            case 'cond':
                return self::truthy(self::run($node['c'], $host)) ? self::run($node['a'], $host) : self::run($node['b'], $host);
            case 'un':
                $v = self::run($node['v'], $host);

                return match ($node['op']) {
                    '-' => -self::number($v),
                    '+' => self::number($v),
                    default => self::truthy($v) ? 0 : 1,
                };
            case 'bin':
                return self::binary($node, $host);
            case 'ref':
                return self::reference($node['parts'], $host);
        }

        throw new SimulationException('Rumus tidak dapat dihitung.');
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function binary(array $node, ExpressionHost $host): int|float|string
    {
        $op = $node['op'];
        if ($op === '&&') {
            return self::truthy(self::run($node['l'], $host)) && self::truthy(self::run($node['r'], $host)) ? 1 : 0;
        }
        if ($op === '||') {
            return self::truthy(self::run($node['l'], $host)) || self::truthy(self::run($node['r'], $host)) ? 1 : 0;
        }

        $l = self::run($node['l'], $host);
        $r = self::run($node['r'], $host);

        switch ($op) {
            case '&':
                return self::text($l).self::text($r);
            case '+':
                return self::number($l) + self::number($r);
            case '-':
                return self::number($l) - self::number($r);
            case '*':
                return self::number($l) * self::number($r);
            case '/':
                $d = self::number($r);

                return $d == 0 ? 0 : self::number($l) / $d;
            case '%':
                $d = self::number($r);

                return $d == 0 ? 0 : fmod(self::number($l), $d);
            case '^':
                return self::number($l) ** self::number($r);
            case '=':
                return self::same($l, $r) ? 1 : 0;
            case '!=':
                return self::same($l, $r) ? 0 : 1;
        }

        $a = self::number($l);
        $b = self::number($r);

        return match ($op) {
            '<' => $a < $b ? 1 : 0,
            '<=' => $a <= $b + 1e-9 ? 1 : 0,
            '>' => $a > $b ? 1 : 0,
            default => $a >= $b - 1e-9 ? 1 : 0,
        };
    }

    /**
     * @param  list<array{name: string, args: ?list<array<string, mixed>>}>  $parts
     */
    private static function reference(array $parts, ExpressionHost $host): int|float|string
    {
        $first = $parts[0];
        $args = $first['args'] === null ? null : array_map(static fn (array $a): int|float|string => self::run($a, $host), $first['args']);
        $rest = [];
        foreach (array_slice($parts, 1) as $part) {
            $rest[] = [
                'name' => $part['name'],
                'args' => $part['args'] === null ? null : array_map(static fn (array $a): int|float|string => self::run($a, $host), $part['args']),
            ];
        }

        if ($args !== null && $rest === []) {
            $result = self::builtin(strtolower($first['name']), $args, $host);
            if ($result !== null) {
                return $result;
            }
        }

        return $host->resolve($first['name'], $args, $rest);
    }

    /**
     * @param  list<int|float|string>  $a
     */
    private static function builtin(string $name, array $a, ExpressionHost $host): int|float|string|null
    {
        $n = static fn (int $i): float => self::number($a[$i] ?? 0);

        return match ($name) {
            'abs' => abs($n(0)),
            'ceil' => ceil($n(0)),
            'floor' => floor($n(0)),
            'round' => round($n(0)),
            'int' => (int) $n(0),
            'sqrt' => $n(0) >= 0 ? sqrt($n(0)) : 0,
            'sin' => sin(deg2rad($n(0))),
            'cos' => cos(deg2rad($n(0))),
            'tan' => tan(deg2rad($n(0))),
            'asin' => rad2deg(asin(max(-1, min(1, $n(0))))),
            'acos' => rad2deg(acos(max(-1, min(1, $n(0))))),
            'atan' => rad2deg(atan($n(0))),
            'atan2' => rad2deg(atan2($n(0), $n(1))),
            'min' => min(array_map(self::number(...), $a ?: [0])),
            'max' => max(array_map(self::number(...), $a ?: [0])),
            'clamp' => max($n(1), min($n(2), $n(0))),
            'lerp' => $n(0) + ($n(1) - $n(0)) * $n(2),
            'distance' => hypot($n(2) - $n(0), $n(3) - $n(1)),
            'angle' => fmod(rad2deg(atan2($n(3) - $n(1), $n(2) - $n(0))) + 360, 360),
            'anglediff' => self::angleDifference($n(0), $n(1)),
            'random' => $host->random(count($a) >= 2 ? $n(0) : 0, count($a) >= 2 ? $n(1) : ($a === [] ? 1 : $n(0))),
            'choose' => $a === [] ? 0 : $a[$host->randomIndex(count($a))],
            'len' => (float) strlen(self::text($a[0] ?? '')),
            'left' => substr(self::text($a[0] ?? ''), 0, max(0, (int) $n(1))),
            'right' => (int) $n(1) <= 0 ? '' : substr(self::text($a[0] ?? ''), -(int) $n(1)),
            'mid' => substr(self::text($a[0] ?? ''), max(0, (int) $n(1)), max(0, (int) $n(2))),
            'lowercase' => strtolower(self::text($a[0] ?? '')),
            'uppercase' => strtoupper(self::text($a[0] ?? '')),
            'zeropad' => str_pad((string) (int) $n(0), max(0, (int) $n(1)), '0', STR_PAD_LEFT),
            'newline' => "\n",
            'pi' => M_PI,
            'float' => $n(0),
            'str' => self::text($a[0] ?? ''),
            default => null,
        };
    }

    private static function angleDifference(float $a, float $b): float
    {
        $d = fmod(abs($a - $b), 360);

        return $d > 180 ? 360 - $d : $d;
    }

    public static function number(mixed $v): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_bool($v)) {
            return $v ? 1.0 : 0.0;
        }

        return is_numeric($v) ? (float) $v : 0.0;
    }

    public static function text(mixed $v): string
    {
        if (is_float($v)) {
            if ($v == floor($v) && abs($v) < 1e15) {
                return (string) (int) $v;
            }

            return rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
        }

        return (string) $v;
    }

    public static function truthy(mixed $v): bool
    {
        return is_string($v) ? $v !== '' && $v !== '0' : self::number($v) != 0;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_string($a) && is_string($b)) {
            return $a === $b;
        }
        if ((is_string($a) && ! is_numeric($a)) || (is_string($b) && ! is_numeric($b))) {
            return self::text($a) === self::text($b);
        }

        return abs(self::number($a) - self::number($b)) < 1e-9;
    }
}
