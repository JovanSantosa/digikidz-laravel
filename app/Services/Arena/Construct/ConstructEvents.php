<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

/**
 * Pembuat potongan JSON event sheet Construct 3. Nama dan parameter mengikuti berkas proyek asli Construct.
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

    private static int $nextSid = 700000000000000;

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
    public static function comment(string $text): array
    {
        return ['eventType' => 'comment', 'text' => $text];
    }

    /**
     * @return array<string, mixed>
     */
    public static function variable(string $name, int|float $initial, string $comment = ''): array
    {
        return [
            'eventType' => 'variable',
            'name' => $name,
            'type' => 'number',
            'initialValue' => (string) $initial,
            'comment' => $comment,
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

    // --- Kondisi ------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public static function onStart(): array
    {
        return self::item('on-start-of-layout', 'System');
    }

    /**
     * @return array<string, mixed>
     */
    public static function everyTick(): array
    {
        return self::item('every-tick', 'System');
    }

    /**
     * @return array<string, mixed>
     */
    public static function everySeconds(int|float $seconds): array
    {
        return self::item('every-x-seconds', 'System', ['interval-seconds' => (string) $seconds]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function onKey(int $keyCode): array
    {
        return self::item('on-key-pressed', 'Keyboard', ['key' => $keyCode]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function keyDown(int $keyCode): array
    {
        return self::item('key-is-down', 'Keyboard', ['key' => $keyCode]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function compare(string $variable, int $comparison, int|float|string $value): array
    {
        return self::item('compare-eventvar', 'System', [
            'variable' => $variable,
            'comparison' => $comparison,
            'value' => (string) $value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function onCollision(string $object, string $other): array
    {
        return self::item('on-collision-with-another-object', $object, ['object' => $other]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function compareY(string $object, int $comparison, string $expression): array
    {
        return self::item('compare-y', $object, ['comparison' => $comparison, 'y-co-ordinate' => $expression]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function isOutsideLayout(string $object, bool $inverted = false): array
    {
        $condition = self::item('is-outside-layout', $object);
        if ($inverted) {
            $condition['isInverted'] = true;
        }

        return $condition;
    }

    /**
     * @return array<string, mixed>
     */
    public static function onObjectClicked(string $object): array
    {
        return self::item('on-object-clicked', 'Mouse', ['mouse-button' => 'left', 'click-type' => 'clicked', 'object-clicked' => $object]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function onClick(): array
    {
        return self::item('on-click', 'Mouse', ['mouse-button' => 'left', 'click-type' => 'clicked']);
    }

    // --- Aksi ----------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public static function set(string $variable, int|float|string $value): array
    {
        return self::item('set-eventvar-value', 'System', ['variable' => $variable, 'value' => (string) $value]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function add(string $variable, int|float|string $value): array
    {
        return self::item('add-to-eventvar', 'System', ['variable' => $variable, 'value' => (string) $value]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function subtract(string $variable, int|float|string $value): array
    {
        return self::item('subtract-from-eventvar', 'System', ['variable' => $variable, 'value' => (string) $value]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function destroy(string $object): array
    {
        return self::item('destroy', $object);
    }

    /**
     * @return array<string, mixed>
     */
    public static function setText(string $object, string $expression): array
    {
        return self::item('set-text', $object, ['text' => $expression]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function createObject(string $object, string $layer, int|float $x, int|float $y): array
    {
        return self::item('create-object', 'System', [
            'object-to-create' => $object,
            'layer' => '"'.$layer.'"',
            'x' => (string) $x,
            'y' => (string) $y,
            'create-hierarchy' => false,
            'template-name' => '""',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function spawn(string $from, string $object, string $layer, int $imagePoint): array
    {
        return self::item('spawn-another-object', $from, [
            'object' => $object,
            'layer' => '"'.$layer.'"',
            'image-point' => (string) $imagePoint,
            'create-hierarchy' => false,
            'template-name' => '""',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function angleToward(string $object, string $x, string $y): array
    {
        return self::item('set-angle-toward-position', $object, ['x' => $x, 'y' => $y]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function goToLayout(string $layout): array
    {
        return self::item('go-to-layout', 'System', ['layout' => $layout]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function restartLayout(): array
    {
        return self::item('restart-layout', 'System');
    }

    /**
     * Kondisi umum untuk objek apa pun (nama id Construct apa adanya).
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public static function condition(string $id, string $objectClass, array $parameters = [], bool $inverted = false): array
    {
        $node = self::item($id, $objectClass, $parameters);
        if ($inverted) {
            $node['isInverted'] = true;
        }

        return $node;
    }

    /**
     * Aksi umum untuk objek apa pun (nama id Construct apa adanya).
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public static function action(string $id, string $objectClass, array $parameters = []): array
    {
        return self::item($id, $objectClass, $parameters);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private static function item(string $id, string $objectClass, array $parameters = []): array
    {
        $node = ['id' => $id, 'objectClass' => $objectClass, 'sid' => self::sid()];
        if ($parameters !== []) {
            $node['parameters'] = $parameters;
        }

        return $node;
    }

    private static function sid(): int
    {
        return self::$nextSid++;
    }
}
