<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox\Rbxl;

/**
 * Tabel tipe properti Roblox yang dipakai penulis peta, beserta nilai bawaan dan enum.
 */
final class RbxlProps
{
    public const STRING = 0x01;

    public const BOOL = 0x02;

    public const INT32 = 0x03;

    public const FLOAT = 0x04;

    public const DOUBLE = 0x05;

    public const UDIM2 = 0x07;

    public const BRICKCOLOR = 0x0B;

    public const COLOR3 = 0x0C;

    public const VECTOR3 = 0x0E;

    public const CFRAME = 0x10;

    public const ENUM = 0x12;

    public const COLOR3UINT8 = 0x1A;

    /** @var array<string, int> */
    public const MATERIAL = [
        'Plastic' => 256, 'SmoothPlastic' => 272, 'Neon' => 288, 'Wood' => 512, 'WoodPlanks' => 528,
        'Marble' => 784, 'Slate' => 800, 'Concrete' => 816, 'Granite' => 832, 'Brick' => 848,
        'Cobblestone' => 880, 'Metal' => 1088, 'Grass' => 1280, 'Sand' => 1296, 'Fabric' => 1312,
        'Glass' => 1568,
    ];

    /** Nilai enum Part.Shape, Font, dan alignment teks. */
    public const SHAPE = ['Ball' => 0, 'Block' => 1];

    public const FONT_FREDOKA = 26;

    public const ALIGN_X = ['Left' => 0, 'Right' => 1, 'Center' => 2];

    public const ALIGN_Y = ['Top' => 0, 'Center' => 1, 'Bottom' => 2];

    /** @var array<string, int> */
    public const FACE = ['Right' => 0, 'Top' => 1, 'Back' => 2, 'Left' => 3, 'Bottom' => 4, 'Front' => 5];

    private const SERVICES = [
        'Workspace', 'Lighting', 'ReplicatedStorage', 'ServerScriptService', 'ServerStorage', 'StarterGui',
        'StarterPack', 'StarterPlayer', 'Players', 'SoundService', 'Teams',
    ];

    public static function isService(string $class): bool
    {
        return in_array($class, self::SERVICES, true);
    }

    public static function typeOf(string $class, string $property): int
    {
        $special = match ($class.'.'.$property) {
            'IntValue.Value' => self::INT32,
            'NumberValue.Value' => self::DOUBLE,
            'StringValue.Value', 'BoolValue.Value' => $class === 'BoolValue' ? self::BOOL : self::STRING,
            'TextLabel.Size', 'TextLabel.Position' => self::UDIM2,
            'PointLight.Color' => self::COLOR3,
            default => null,
        };
        if ($special !== null) {
            return $special;
        }

        return match ($property) {
            'Source', 'ActionText', 'ObjectText', 'Text' => self::STRING,
            'Anchored', 'CanCollide', 'CanTouch', 'CanQuery', 'Locked', 'Enabled', 'Disabled', 'TextScaled', 'TextWrapped', 'RichText', 'CastShadow' => self::BOOL,
            'BorderSizePixel' => self::INT32,
            'Transparency', 'Reflectance', 'Brightness', 'Range', 'Rate', 'HoldDuration', 'MaxActivationDistance', 'Health', 'MaxHealth', 'WalkSpeed', 'TextTransparency', 'BackgroundTransparency', 'ClockTime', 'PixelsPerStud', 'TextSize' => self::FLOAT,
            'Size' => self::VECTOR3,
            'CFrame' => self::CFRAME,
            'Color' => self::COLOR3UINT8,
            'BackgroundColor3', 'TextColor3', 'Ambient', 'OutdoorAmbient' => self::COLOR3,
            'BrickColor' => self::BRICKCOLOR,
            'Material', 'Face', 'Shape', 'Font', 'TextXAlignment', 'TextYAlignment', 'SizingMode' => self::ENUM,
            default => throw new \LogicException('Properti belum didaftarkan: '.$class.'.'.$property),
        };
    }

    public static function serializedName(string $class, string $property): string
    {
        return $property === 'Color' && $class !== 'PointLight' ? 'Color3uint8' : $property;
    }

    public static function defaultOf(string $class, string $property, int $type): mixed
    {
        $known = match ($property) {
            'CanCollide', 'CanTouch', 'CanQuery', 'Enabled', 'CastShadow' => true,
            'Brightness' => 1.0,
            'Range' => 8.0,
            'Rate' => 20.0,
            'MaxActivationDistance' => 32.0,
            'Material' => self::MATERIAL['Plastic'],
            'Face' => self::FACE['Front'],
            'Shape' => 1,
            'TextXAlignment' => 2,
            'TextYAlignment' => 1,
            'TextSize' => 14.0,
            'PixelsPerStud' => 50.0,
            'Size' => $class === 'TextLabel' ? [0.0, 0, 0.0, 0] : [4.0, 1.0, 2.0],
            default => null,
        };
        if ($known !== null) {
            return $known;
        }

        return match ($type) {
            self::STRING => '',
            self::BOOL => false,
            self::INT32, self::BRICKCOLOR, self::ENUM => 0,
            self::FLOAT, self::DOUBLE => 0.0,
            self::UDIM2 => [0.0, 0, 0.0, 0],
            self::COLOR3 => [1.0, 1.0, 1.0],
            self::COLOR3UINT8 => [0.64, 0.64, 0.64],
            self::VECTOR3, self::CFRAME => [0.0, 0.0, 0.0],
            default => 0,
        };
    }
}
