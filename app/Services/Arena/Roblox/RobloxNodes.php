<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Services\Arena\Roblox\Rbxl\RbxlProps;

/**
 * Pembuat simpul objek Roblox untuk {@see Rbxl\RbxlWriter}.
 */
final class RobloxNodes
{
    /**
     * @param  array<string, mixed>  $props
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function node(string $class, string $name, array $props = [], array $children = [], array $attributes = []): array
    {
        return ['class' => $class, 'name' => $name, 'props' => $props, 'children' => $children, 'attributes' => $attributes];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $position
     * @param  array{0: float, 1: float, 2: float}  $size
     * @param  array{0: int, 1: int, 2: int}  $rgb
     * @param  array<string, mixed>  $extra
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    public static function part(string $name, array $position, array $size, array $rgb, string $material = 'Plastic', array $extra = [], array $children = [], string $class = 'Part'): array
    {
        $props = array_merge([
            'Size' => $size,
            'CFrame' => $position,
            'Color' => [$rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255],
            'Material' => RbxlProps::MATERIAL[$material],
            'Anchored' => true,
        ], $extra);

        return self::node($class, $name, $props, $children);
    }

    /**
     * Bagian dekorasi: terkunci supaya tidak ikut terpilih saat peserta mengklik di viewport.
     *
     * @param  array{0: float, 1: float, 2: float}  $position
     * @param  array{0: float, 1: float, 2: float}  $size
     * @param  array{0: int, 1: int, 2: int}  $rgb
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function decor(string $name, array $position, array $size, array $rgb, string $material = 'Plastic', array $extra = []): array
    {
        return self::part($name, $position, $size, $rgb, $material, ['Locked' => true, ...$extra]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function script(string $name, string $source): array
    {
        return self::node('Script', $name, ['Source' => $source]);
    }

    /**
     * Bagian bulat (bola) untuk semak, tajuk pohon, dan bunga.
     *
     * @param  array{0: float, 1: float, 2: float}  $position
     * @param  array{0: float, 1: float, 2: float}  $size
     * @param  array{0: int, 1: int, 2: int}  $rgb
     * @return array<string, mixed>
     */
    public static function ball(string $name, array $position, array $size, array $rgb, string $material = 'SmoothPlastic', bool $solid = false): array
    {
        return self::decor($name, $position, $size, $rgb, $material, ['Shape' => RbxlProps::SHAPE['Ball'], 'CanCollide' => $solid]);
    }

    /**
     * Papan berisi tulisan di sebuah Part (SurfaceGui + TextLabel).
     *
     * @param  array{0: float, 1: float, 2: float}  $position
     * @param  array{0: float, 1: float, 2: float}  $size
     * @param  array{0: int, 1: int, 2: int}  $background
     * @param  array{0: int, 1: int, 2: int}  $textColor
     * @param  int|null  $textSize  ukuran huruf dalam piksel kanvas (50 piksel per stud); null berarti otomatis menyesuaikan
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function panel(string $name, array $position, array $size, string $face, string $text, array $background, array $textColor = [255, 255, 255], ?int $textSize = null, string $align = 'Center', string $vertical = 'Center', array $extra = []): array
    {
        $props = [
            'Size' => [0.94, 0, 0.9, 0],
            'Position' => [0.03, 0, 0.05, 0],
            'BackgroundTransparency' => 1.0,
            'BorderSizePixel' => 0,
            'TextColor3' => [$textColor[0] / 255, $textColor[1] / 255, $textColor[2] / 255],
            'Font' => RbxlProps::FONT_FREDOKA,
            'TextWrapped' => true,
            'RichText' => true,
            'TextXAlignment' => RbxlProps::ALIGN_X[$align],
            'TextYAlignment' => RbxlProps::ALIGN_Y[$vertical],
            'Text' => $text,
        ];
        if ($textSize === null) {
            $props['TextScaled'] = true;
        } else {
            $props['TextSize'] = (float) $textSize;
        }

        $label = self::node('TextLabel', 'Teks', $props);
        $gui = self::node('SurfaceGui', 'Tulisan', [
            'Face' => RbxlProps::FACE[$face],
            'SizingMode' => 1,
            'PixelsPerStud' => 50.0,
        ], [$label]);

        return self::part($name, $position, $size, $background, 'SmoothPlastic', ['Locked' => true, ...$extra], [$gui]);
    }
}
