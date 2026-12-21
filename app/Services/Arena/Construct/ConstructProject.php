<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Exceptions\ArenaException;
use App\Services\Arena\Construct\Sim\Behaviors;
use ZipArchive;

/**
 * Membaca dan menulis berkas proyek tunggal Construct 3 (.c3p): arsip ZIP berisi project.c3proj,
 * objectTypes, layouts, eventSheets, dan gambar. Hasil bacaan dipakai mesin tiruan untuk menilai.
 */
final class ConstructProject
{
    public const MAX_PROJECT_BYTES = 12 * 1024 * 1024;

    private const MAX_FILES = 1200;

    private const MAX_TOTAL_BYTES = 48 * 1024 * 1024;

    private const MAX_JSON_BYTES = 2 * 1024 * 1024;

    private const MAX_SHEETS = 60;

    private const MAX_LAYOUTS = 60;

    private const MAX_TYPES = 200;

    private const ADDONS = [
        'Sprite' => ['plugin', 'Sprite'],
        'Text' => ['plugin', 'Text'],
        'TiledBg' => ['plugin', 'Tiled Background'],
        'progressbar' => ['plugin', 'Progress bar'],
        'Keyboard' => ['plugin', 'Keyboard'],
        'Mouse' => ['plugin', 'Mouse'],
        'Platform' => ['behavior', 'Platform'],
        'Car' => ['behavior', 'Car'],
        'EightDir' => ['behavior', '8 Direction'],
        'Bullet' => ['behavior', 'Bullet'],
        'solid' => ['behavior', 'Solid'],
        'jumpthru' => ['behavior', 'Jump-thru'],
        'scrollto' => ['behavior', 'Scroll To'],
    ];

    /**
     * Menyusun berkas .c3p dari spesifikasi proyek (lihat ConstructMap).
     *
     * @param  array<string, mixed>  $spec
     */
    public function write(array $spec, string $title): string
    {
        $files = [];
        $images = [];
        $sid = 410000000000000;
        $imageId = 7000000;
        $addons = [];
        $typeNames = [];
        $uid = 1;

        $addon = function (string $id) use (&$addons): void {
            if (isset(self::ADDONS[$id])) {
                [$kind, $name] = self::ADDONS[$id];
                $addons[$kind.':'.$id] = ['type' => $kind, 'id' => $id, 'name' => $name, 'author' => 'Scirra', 'bundled' => false];
            }
        };

        foreach (['Keyboard', 'Mouse'] as $single) {
            $addon($single);
            $typeNames[] = $single;
            $files['objectTypes/'.$single.'.json'] = [
                'name' => $single,
                'plugin-id' => $single,
                'sid' => $sid++,
                'singleglobal-inst' => ['type' => $single, 'properties' => [], 'uid' => $uid++, 'sid' => $sid++, 'tags' => ''],
            ];
        }

        foreach ($spec['types'] as $name => $type) {
            $typeNames[] = $name;
            $plugin = (string) $type['plugin'];
            $addon($plugin);
            $behaviorTypes = [];
            foreach ($type['behaviors'] ?? [] as [$behaviorId, $behaviorName]) {
                $addon($behaviorId);
                $behaviorTypes[] = ['behaviorId' => $behaviorId, 'name' => $behaviorName, 'sid' => $sid++];
            }
            $variables = [];
            foreach ($type['instVars'] ?? [] as [$varName, $kind, $initial]) {
                $variables[] = ['name' => $varName, 'type' => $kind, 'initialValue' => (string) $initial, 'comment' => '', 'sid' => $sid++];
            }
            $json = [
                'name' => $name,
                'plugin-id' => $plugin,
                'sid' => $sid++,
                'isGlobal' => false,
                'editorNewInstanceIsReplica' => true,
                'instanceVariables' => $variables,
                'behaviorTypes' => $behaviorTypes,
                'effectTypes' => [],
            ];

            if ($plugin === 'Sprite' || $plugin === 'TiledBg') {
                [$bytes, $width, $height] = $this->art((string) $type['art']);
                $frame = [
                    'width' => $width,
                    'height' => $height,
                    'originX' => $type['origin'][0] ?? 0.5,
                    'originY' => $type['origin'][1] ?? 0.5,
                    'originalSource' => '',
                    'exportFormat' => 'lossless',
                    'exportQuality' => 0.8,
                    'fileType' => 'image/png',
                    'imageSpriteId' => $imageId++,
                    'collisionPoly' => ['points' => [0, 0, 1, 0, 1, 1, 0, 1]],
                    'useCollisionPoly' => true,
                    'duration' => 1,
                    'tag' => '',
                ];
                if (! empty($type['points'])) {
                    $frame['imagePoints'] = array_map(
                        static fn (array $p, int $i): array => ['name' => 'Image Point '.($i + 1), 'x' => $p[0], 'y' => $p[1]],
                        $type['points'],
                        array_keys($type['points']),
                    );
                }
                if ($plugin === 'Sprite') {
                    $items = [];
                    foreach ($type['animations'] ?? ['Animation 1' => $type['art']] as $animation => $animationArt) {
                        [$animationBytes] = $this->art((string) $animationArt);
                        $items[] = [
                            'frames' => [['imageSpriteId' => $imageId++] + $frame],
                            'sid' => $sid++,
                            'name' => $animation,
                            'isLooping' => true,
                            'isPingPong' => false,
                            'repeatCount' => 1,
                            'repeatTo' => 0,
                            'speed' => 5,
                        ];
                        $images['images/'.strtolower($name).'-'.strtolower($animation).'-000.png'] = $animationBytes;
                    }
                    $json['animations'] = ['items' => $items, 'subfolders' => []];
                } else {
                    unset($frame['duration'], $frame['collisionPoly']);
                    $json['image'] = $frame;
                    $images['images/'.strtolower($name).'.png'] = $bytes;
                }
            }
            $files['objectTypes/'.$name.'.json'] = $json;
        }

        $layoutNames = [];
        foreach ($spec['layouts'] as $layout) {
            $layoutNames[] = $layout['name'];
            $layers = [];
            foreach ($layout['layers'] as $layer) {
                $instances = [];
                foreach ($layer['instances'] as $instance) {
                    $instances[] = $this->instanceJson($instance, $spec['types'][$instance['type']], $uid++, $sid++);
                }
                $layers[] = [
                    'name' => $layer['name'],
                    'overriden' => 0,
                    'subLayers' => [],
                    'instances' => $instances,
                    'sid' => $sid++,
                    'effectTypes' => [],
                    'isInitiallyVisible' => true,
                    'isInitiallyInteractive' => true,
                    'isHTMLElementsLayer' => false,
                    'color' => [1, 1, 1, 1],
                    'backgroundColor' => [...($layer['color'] ?? [0, 0, 0]), 1],
                    'isTransparent' => $layer['transparent'] ?? false,
                    'parallaxX' => 1,
                    'parallaxY' => 1,
                    'scaleRate' => 1,
                    'zElevation' => 0,
                    'global' => false,
                    'sampling' => 'auto',
                    'forceOwnTexture' => false,
                    'renderingMode' => '3d',
                    'drawOrder' => 'z-order',
                    'useRenderCells' => false,
                    'blendMode' => 'normal',
                ];
            }
            $files['layouts/'.$layout['name'].'.json'] = [
                'name' => $layout['name'],
                'layers' => $layers,
                'sid' => $sid++,
                'nonworld-instances' => [],
                'effectTypes' => [],
                'width' => $layout['width'],
                'height' => $layout['height'],
                'unboundedScrolling' => false,
                'sampling' => 'auto',
                'vpX' => 0.5,
                'vpY' => 0.5,
                'projection' => 'perspective',
                'eventSheet' => $layout['sheet'],
            ];
        }

        $sheetNames = [];
        foreach ($spec['sheets'] as $sheet) {
            $sheetNames[] = $sheet['name'];
            $files['eventSheets/'.$sheet['name'].'.json'] = $sheet;
        }

        $folder = static fn (array $items): array => ['items' => $items, 'subfolders' => []];
        $template = base_path('resources/construct/template');
        $icons = [];
        foreach (['icon-16', 'icon-32', 'icon-64', 'icon-128', 'icon-256', 'icon-512', 'loading-logo'] as $icon) {
            $icons[] = ['name' => $icon.'.png', 'type' => 'image/png', 'sid' => $sid++, 'icon-info' => ['purpose' => $icon === 'loading-logo' ? 'loading-logo' : 'app-icon']];
            $images['icons/'.$icon.'.png'] = (string) file_get_contents($template.'/icons/'.$icon.'.png');
        }
        $files['timelines/Timeline 1.json'] = json_decode((string) file_get_contents($template.'/Timeline 1.json'), true);
        $files['flowcharts/Flowchart 1.json'] = json_decode((string) file_get_contents($template.'/Flowchart 1.json'), true);

        $files['project.c3proj'] = [
            'projectFormatVersion' => 1,
            'savedWithRelease' => 47603,
            'name' => $title,
            'runtime' => 'c3',
            'useWorker' => 'auto',
            'bundleAddons' => false,
            'usedAddons' => array_values($addons),
            'uniqueId' => 'dk'.substr(md5($title), 0, 9),
            'objectTypes' => $folder($typeNames),
            'functionsName' => 'Functions',
            'autosaveData' => null,
            'containers' => [],
            'families' => $folder([]),
            'layouts' => $folder($layoutNames),
            'eventSheets' => $folder($sheetNames),
            'rootFileFolders' => [
                'script' => $folder([]), 'sound' => $folder([]), 'music' => $folder([]), 'video' => $folder([]),
                'font' => $folder([]), 'icon' => $folder($icons), 'general' => $folder([]),
            ],
            'timelines' => ['items' => ['Timeline 1'], 'subfolders' => [$folder([])]],
            'flowcharts' => $folder(['Flowchart 1']),
            'models3d' => $folder([]),
            'properties' => [
                'description' => '', 'version' => '1.0.0.0', 'autoIncrementVersion' => false, 'author' => 'DIGIKIDZ', 'authorEmail' => '',
                'authorWebsite' => '', 'appId' => '', 'pixelRounding' => false, 'zAxisScale' => 'regular', 'fov' => 0.7853981633974483,
                'useLoaderLayout' => false, 'fullscreenMode' => 'letterbox-scale', 'fullscreenQuality' => 'high', 'viewportFit' => 'auto',
                'backgroundColor' => [0, 0, 0, 0], 'splashColor' => [1, 1, 1, 0], 'useThemeColor' => false, 'themeColor' => [1, 1, 1, 0],
                'orientations' => 'landscape', 'webgpu' => 'auto', 'multitexturing' => 'auto', 'gpuPreference' => 'high-performance',
                'framerateMode' => 'vsync', 'fixedFramerate' => 30, 'sampling' => 'trilinear', 'downscaling' => 'medium',
                'renderingMode' => 'auto', 'anisotropicFiltering' => 'auto', 'zNear' => 1, 'zFar' => 10000, 'maxSpriteSheetSize' => 2048,
                'loaderStyle' => 'splash', 'preloadSounds' => true, 'uidAllocationMode' => 'increment', 'cordovaiOSScheme' => 'app',
                'cordovaAndroidScheme' => 'https', 'exportFileStructure' => 'folders', 'scriptsType' => 'module',
            ],
            'viewportWidth' => $spec['viewport'][0],
            'viewportHeight' => $spec['viewport'][1],
            'firstLayout' => null,
        ];

        $encoded = array_map(
            static fn (array $data): string => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $files,
        );

        return $this->zip(['project.c3proj' => $encoded['project.c3proj']] + $encoded + $images);
    }

    /**
     * @param  array<string, mixed>  $instance
     * @param  array<string, mixed>  $type
     * @return array<string, mixed>
     */
    private function instanceJson(array $instance, array $type, int $uid, int $sid): array
    {
        $plugin = (string) $type['plugin'];
        $properties = match ($plugin) {
            'Sprite' => ['initially-visible' => $instance['visible'] ?? true, 'initial-animation' => $instance['animation'] ?? (array_key_first($type['animations'] ?? []) ?? 'Animation 1'), 'initial-frame' => 0, 'enable-collisions' => $instance['collisions'] ?? true, 'live-preview' => false],
            'TiledBg' => ['initially-visible' => true, 'origin' => 'top-left', 'wrap-horizontal' => 'repeat', 'wrap-vertical' => 'repeat', 'image-offset-x' => 0, 'image-offset-y' => 0, 'image-scale-x' => 1, 'image-scale-y' => 1, 'image-angle' => 0, 'enable-tile-randomization' => false, 'x-random' => 1, 'y-random' => 1, 'angle-random' => 1, 'blend-margin-x' => 0.1, 'blend-margin-y' => 0.1],
            'Text' => ['text' => $instance['text'] ?? '', 'enable-bbcode' => true, 'font' => 'Arial', 'size' => $instance['size'] ?? 24, 'line-height' => 0, 'bold' => true, 'italic' => false, 'color' => $instance['color'] ?? [1, 1, 1, 1], 'horizontal-alignment' => 'left', 'vertical-alignment' => 'top', 'wrapping' => 'word', 'text-direction' => 'ltr', 'icon-set' => -1, 'initially-visible' => true, 'origin' => 'top-left', 'read-aloud' => false],
            'progressbar' => ['value' => $instance['value'] ?? 0, 'maximum' => $instance['max'] ?? 100, 'tooltip' => '', 'initially-visible' => true, 'id' => '', 'class' => ''],
            default => [],
        };

        $behaviors = [];
        foreach ($type['behaviors'] ?? [] as [$behaviorId, $behaviorName]) {
            $given = $instance['behaviors'][$behaviorName] ?? [];
            $behaviors[$behaviorName] = ['properties' => array_replace($this->behaviorProperties($behaviorId), $given)];
        }

        $origin = $plugin === 'Sprite' ? ($type['origin'] ?? [0.5, 0.5]) : [0, 0];

        return [
            'type' => $instance['type'],
            'properties' => $properties,
            'uid' => $uid,
            'sid' => $sid,
            'tags' => '',
            'instanceVariables' => (object) ($instance['vars'] ?? []),
            'behaviors' => (object) $behaviors,
            'instanceFolderItem' => ['sid' => $sid, 'expanded' => true],
            'showing' => true,
            'locked' => false,
            'world' => [
                'x' => $instance['x'],
                'y' => $instance['y'],
                'width' => $instance['w'],
                'height' => $instance['h'],
                'originX' => $origin[0],
                'originY' => $origin[1],
                'color' => [1, 1, 1, 1],
                'z' => 0,
                'angle' => deg2rad((float) ($instance['angle'] ?? 0)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function behaviorProperties(string $behaviorId): array
    {
        return match ($behaviorId) {
            'Platform' => Behaviors::defaults('platform') + ['enabled' => true],
            'Car' => ['max-speed' => 350, 'acceleration' => 200, 'deceleration' => 300, 'steer-speed' => 225, 'drift-recover' => 185, 'friction' => 0.4, 'turn-while-stopped' => false, 'set-angle' => true, 'default-controls' => true, 'enabled' => true],
            'EightDir' => ['max-speed' => 200, 'acceleration' => 600, 'deceleration' => 500, 'directions' => 'dir-8', 'set-angle' => 'smooth', 'allow-sliding' => false, 'default-controls' => true, 'enabled' => true],
            'Bullet' => ['speed' => 400, 'acceleration' => 0, 'gravity' => 0, 'bounce-off-solids' => false, 'set-angle' => true, 'enabled' => true],
            'solid' => ['enabled' => true, 'use-instance-tags' => true, 'tags' => ''],
            default => ['enabled' => true],
        };
    }

    /**
     * @return array{string, int, int}
     */
    private function art(string $name): array
    {
        $path = base_path('resources/construct/art/'.$name.'.png');
        $bytes = is_file($path) ? file_get_contents($path) : false;
        $size = $bytes === false ? false : getimagesizefromstring($bytes);
        if ($bytes === false || $size === false) {
            throw new ArenaException('Gambar misi Construct tidak ditemukan: '.$name, 500);
        }

        return [$bytes, (int) $size[0], (int) $size[1]];
    }

    /**
     * Membaca proyek peserta menjadi struktur yang dipahami mesin tiruan.
     *
     * @return array{viewport: array{int, int}, types: array<string, array<string, mixed>>, layouts: array<string, array<string, mixed>>, sheets: array<string, array<string, mixed>>}
     */
    public function read(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_PROJECT_BYTES) {
            throw new ArenaException('Ukuran proyek melebihi 12 MB.', 413);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'c3p_');
        if ($tmpPath === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat diproses.');
        }

        try {
            file_put_contents($tmpPath, $bytes);
            $zip = new ZipArchive;
            if ($zip->open($tmpPath) !== true) {
                throw new ArenaException('Berkas .c3p tidak valid. Pastikan kamu menyimpannya sebagai proyek tunggal (.c3p).');
            }

            try {
                $raw = $this->readEntries($zip);
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($tmpPath);
        }

        $header = $this->decode($raw['project'] ?? '') ?? throw new ArenaException('Berkas proyek Construct tidak lengkap. Unggah berkas .c3p dari Construct.');

        $types = [];
        foreach ($raw['types'] as $json) {
            $type = $this->decode($json);
            if ($type !== null && is_string($type['name'] ?? null)) {
                $types[$type['name']] = $this->parseType($type);
            }
        }

        $layouts = [];
        foreach ($raw['layouts'] as $json) {
            $layout = $this->decode($json);
            if ($layout !== null && is_string($layout['name'] ?? null)) {
                $layouts[$layout['name']] = [
                    'width' => (float) ($layout['width'] ?? 0),
                    'height' => (float) ($layout['height'] ?? 0),
                    'sheet' => is_string($layout['eventSheet'] ?? null) ? $layout['eventSheet'] : null,
                    'unbounded' => ! empty($layout['unboundedScrolling']),
                    'layers' => $this->parseLayers($layout['layers'] ?? []),
                ];
            }
        }

        $sheets = [];
        foreach ($raw['sheets'] as $json) {
            $sheet = $this->decode($json);
            if ($sheet !== null && is_string($sheet['name'] ?? null) && is_array($sheet['events'] ?? null)) {
                $sheets[$sheet['name']] = $sheet;
            }
        }

        return [
            'viewport' => [max(100, (int) ($header['viewportWidth'] ?? 800)), max(100, (int) ($header['viewportHeight'] ?? 600))],
            'types' => $types,
            'layouts' => $layouts,
            'sheets' => $sheets,
        ];
    }

    /**
     * @param  array<string, mixed>  $type
     * @return array<string, mixed>
     */
    private function parseType(array $type): array
    {
        $frame = is_array($type['animations']['items'][0]['frames'][0] ?? null)
            ? $type['animations']['items'][0]['frames'][0]
            : (is_array($type['image'] ?? null) ? $type['image'] : []);

        $points = [];
        foreach (is_array($frame['imagePoints'] ?? null) ? $frame['imagePoints'] : [] as $point) {
            if (is_array($point)) {
                $points[] = [(float) ($point['x'] ?? 0), (float) ($point['y'] ?? 0)];
            }
        }

        $variables = [];
        foreach (is_array($type['instanceVariables'] ?? null) ? $type['instanceVariables'] : [] as $variable) {
            if (is_array($variable) && is_string($variable['name'] ?? null)) {
                $variables[] = ['name' => $variable['name'], 'initial' => $variable['initialValue'] ?? 0];
            }
        }

        $behaviors = [];
        foreach (is_array($type['behaviorTypes'] ?? null) ? $type['behaviorTypes'] : [] as $behavior) {
            if (is_array($behavior) && is_string($behavior['behaviorId'] ?? null) && is_string($behavior['name'] ?? null)) {
                $behaviors[] = ['id' => $behavior['behaviorId'], 'name' => $behavior['name']];
            }
        }

        return [
            'plugin' => (string) ($type['plugin-id'] ?? ''),
            'frame' => [(float) ($frame['width'] ?? 0), (float) ($frame['height'] ?? 0)],
            'origin' => [(float) ($frame['originX'] ?? 0.5), (float) ($frame['originY'] ?? 0.5)],
            'points' => $points,
            'instVars' => $variables,
            'behaviors' => $behaviors,
        ];
    }

    /**
     * @return list<array{name: string, instances: list<array<string, mixed>>}>
     */
    private function parseLayers(mixed $layers): array
    {
        $result = [];
        foreach (is_array($layers) ? $layers : [] as $layer) {
            if (! is_array($layer)) {
                continue;
            }
            $instances = [];
            foreach (is_array($layer['instances'] ?? null) ? $layer['instances'] : [] as $instance) {
                if (is_array($instance) && is_string($instance['type'] ?? null)) {
                    $instances[] = $instance;
                }
            }
            $result[] = ['name' => (string) ($layer['name'] ?? ''), 'instances' => $instances];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $json): ?array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{project: string, types: list<string>, layouts: list<string>, sheets: list<string>}
     */
    private function readEntries(ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        if ($count > self::MAX_FILES) {
            throw new ArenaException('Proyek terlalu besar.');
        }

        $total = 0;
        $found = ['project' => null, 'types' => [], 'layouts' => [], 'sheets' => []];
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $size = (int) ($stat['size'] ?? 0);
            $total += $size;
            if ($total > self::MAX_TOTAL_BYTES) {
                throw new ArenaException('Proyek terlalu besar.');
            }

            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
            if ($name === 'project.c3proj') {
                $found['project'] = $i;

                continue;
            }
            if (preg_match('#^(objectTypes|layouts|eventSheets)/[^/]+\.json$#i', $name, $match) !== 1 || str_ends_with(strtolower($name), '.uistate.json')) {
                continue;
            }
            if ($size > self::MAX_JSON_BYTES) {
                throw new ArenaException('Salah satu berkas di dalam proyek terlalu besar.');
            }
            $group = ['objecttypes' => 'types', 'layouts' => 'layouts', 'eventsheets' => 'sheets'][strtolower($match[1])];
            $found[$group][$name] = $i;
        }

        if ($found['project'] === null) {
            throw new ArenaException('Berkas proyek Construct tidak lengkap. Unggah berkas .c3p dari Construct.');
        }
        if (count($found['sheets']) > self::MAX_SHEETS || count($found['layouts']) > self::MAX_LAYOUTS || count($found['types']) > self::MAX_TYPES) {
            throw new ArenaException('Proyek terlalu besar.');
        }

        $read = function (int $index) use ($zip): string {
            $content = $zip->getFromIndex($index, self::MAX_JSON_BYTES + 1);
            if ($content === false || strlen($content) > self::MAX_JSON_BYTES) {
                throw new ArenaException('Salah satu berkas di dalam proyek terlalu besar.');
            }

            return $content;
        };

        $result = ['project' => $read($found['project']), 'types' => [], 'layouts' => [], 'sheets' => []];
        foreach (['types', 'layouts', 'sheets'] as $group) {
            ksort($found[$group]);
            foreach ($found[$group] as $index) {
                $result[$group][] = $read($index);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'c3p_');
        if ($tmpPath === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
            }
            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();

            $bytes = file_get_contents($tmpPath);
        } finally {
            @unlink($tmpPath);
        }

        if ($bytes === false) {
            throw new ArenaException('Berkas proyek Construct tidak dapat dibuat.', 500);
        }

        return $bytes;
    }
}
