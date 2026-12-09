<?php

declare(strict_types=1);

namespace App\Services\Arena;

enum Track: string
{
    case Scratch = 'scratch';
    case Construct = 'construct';
    case Roblox = 'roblox';

    public function label(): string
    {
        return match ($this) {
            self::Scratch => 'Scratch',
            self::Construct => 'Construct',
            self::Roblox => 'Roblox Studio',
        };
    }
}
