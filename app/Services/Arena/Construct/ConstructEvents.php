<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

/**
 * Pembuat potongan JSON event sheet Construct 3 untuk berkas awal dan solusi referensi.
 */
final class ConstructEvents
{
    public const EQUAL = 0;

    public const NOT_EQUAL = 1;

    public const LESS = 2;

    public const LESS_OR_EQUAL = 3;

    public const GREATER = 4;

    public const GREATER_OR_EQUAL = 5;

    public const KEY_LEFT = 37;

    public const KEY_UP = 38;

    public const KEY_RIGHT = 39;

    public const KEY_DOWN = 40;

    public const KEY_SPACE = 32;

    private static int $nextSid = 100000000000000;

    /**
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    public static function sheet(string $name, array $events): array
    {
        return ['name' => $name, 'events' => $events, 'sid' => self::sid()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function variable(string $name, int|float $initial): array
    {
        return [
            'eventType' => 'variable',
            'name' => $name,
            'type' => 'number',
            'initialValue' => (string) $initial,
            'comment' => '',
            'isStatic' => false,
            'isConstant' => false,
            'sid' => self::sid(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $conditions
     * @param  list<array<string, mixed>>  $actions
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    public static function block(array $conditions, array $actions, array $children = []): array
    {
        $event = [
            'eventType' => 'block',
            'conditions' => $conditions,
            'actions' => $actions,
            'sid' => self::sid(),
        ];
        if ($children !== []) {
            $event['children'] = $children;
        }

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    public static function onStart(): array
    {
        return self::condition('on-start-of-layout', 'System');
    }

    /**
     * @return array<string, mixed>
     */
    public static function onKey(int $keyCode): array
    {
        return self::condition('on-key-pressed', 'Keyboard', ['key' => $keyCode]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function compare(string $variable, int $comparison, int|float $value): array
    {
        return self::condition('compare-eventvar', 'System', [
            'variable' => $variable,
            'comparison' => $comparison,
            'value' => (string) $value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function repeat(int $count): array
    {
        return self::condition('repeat', 'System', ['count' => (string) $count]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function set(string $variable, int|float $value): array
    {
        return self::action('set-eventvar-value', $variable, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public static function add(string $variable, int|float $value): array
    {
        return self::action('add-to-eventvar', $variable, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public static function subtract(string $variable, int|float $value): array
    {
        return self::action('subtract-from-eventvar', $variable, $value);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private static function condition(string $id, string $objectClass, array $parameters = []): array
    {
        $condition = ['id' => $id, 'objectClass' => $objectClass, 'sid' => self::sid()];
        if ($parameters !== []) {
            $condition['parameters'] = $parameters;
        }

        return $condition;
    }

    /**
     * @return array<string, mixed>
     */
    private static function action(string $id, string $variable, int|float $value): array
    {
        return [
            'id' => $id,
            'objectClass' => 'System',
            'sid' => self::sid(),
            'parameters' => ['variable' => $variable, 'value' => (string) $value],
        ];
    }

    private static function sid(): int
    {
        return self::$nextSid++;
    }
}
