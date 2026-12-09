<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

/**
 * Yang diketahui oleh dunia permainan dan dibutuhkan penghitung rumus.
 */
interface ExpressionHost
{
    /**
     * Menjawab nama yang bukan fungsi bawaan: variabel, nilai sistem, atau "Objek.Properti".
     *
     * @param  list<int|float|string>|null  $args
     * @param  list<array{name: string, args: ?list<int|float|string>}>  $rest
     */
    public function resolve(string $name, ?array $args, array $rest): int|float|string;

    public function random(float $low, float $high): float;

    public function randomIndex(int $count): int;
}
