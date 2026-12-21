<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Services\Arena\Roblox\Rbxl\RbxlDocument;

/**
 * Menilai peta Roblox peserta: tiap misi dijalankan di proses Luau sendiri di atas mesin tiruan.
 */
final class RobloxJudge
{
    private const MAX_STRING = 200_000;

    private ?string $engine = null;

    public function __construct(
        private readonly RobloxMissions $missions,
        private readonly LuauRunner $runner,
    ) {}

    /**
     * @return list<array{ok: bool, note?: string}>
     */
    public function judgeAll(RbxlDocument $document): array
    {
        $ids = array_map(static fn (array $mission): int => (int) $mission['id'], $this->missions->all());

        return array_values($this->judge($document, $ids));
    }

    /**
     * Menilai tiga soal latihan sederhana (rumah Latihan1 sampai Latihan3).
     *
     * @return list<array{ok: bool, note?: string}>
     */
    public function judgePracticeSet(RbxlDocument $document): array
    {
        return array_values($this->judge($document, [0, 1, 2], true));
    }

    /**
     * @return array{ok: bool, note?: string}
     */
    public function judgePractice(RbxlDocument $document): array
    {
        return $this->judge($document, [-1])[-1];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{ok: bool, note?: string}>
     */
    private function judge(RbxlDocument $document, array $ids, bool $practiceSet = false): array
    {
        $results = [];
        $jobs = [];
        $replicated = $this->replicatedNodes($document);

        foreach ($ids as $id) {
            $meta = ($practiceSet ? $this->missions->findPractice($id) : $this->missions->find($id)) ?? throw new \InvalidArgumentException('Misi tidak dikenal.');
            $house = $this->findHouse($document, (string) $meta['slug']);
            if ($house === null) {
                $results[$id] = ['ok' => false, 'note' => 'Rumah "'.$meta['slug'].'" tidak ditemukan. Jangan hapus atau ganti nama Model rumah.'];

                continue;
            }

            $token = 'ARENA-'.bin2hex(random_bytes(12)).'-';
            $jobs[$id] = [
                'program' => $this->program($id, $this->fromDocument($document, $house), $replicated, $token, $practiceSet),
                'token' => $token,
            ];
        }

        foreach ($this->runner->runMany($jobs) as $id => $result) {
            $results[$id] = $result;
        }
        ksort($results);

        return $results;
    }

    private function findHouse(RbxlDocument $document, string $slug): ?int
    {
        $workspace = $document->childNamed(null, 'Workspace');
        if ($workspace === null) {
            return null;
        }
        $prefix = explode('_', $slug)[0].'_';
        foreach ($document->children($workspace) as $ref) {
            $instance = $document->get($ref);
            if ($instance !== null && $instance['class'] === 'Model' && ($instance['name'] === $slug || str_starts_with($instance['name'], $prefix))) {
                return $ref;
            }
        }

        return null;
    }

    /**
     * Isi ReplicatedStorage peserta, atau milik panitia bila kosong.
     *
     * @return list<array<string, mixed>>
     */
    private function replicatedNodes(RbxlDocument $document): array
    {
        $storage = $document->childNamed(null, 'ReplicatedStorage');
        if ($storage !== null && $document->children($storage) !== []) {
            return array_map(fn (int $ref): array => $this->fromDocument($document, $ref), $document->children($storage));
        }

        return array_map($this->fromWriterNode(...), $this->missions->replicated());
    }

    /**
     * @param  array<string, mixed>  $house
     * @param  list<array<string, mixed>>  $replicated
     */
    private function program(int $id, array $house, array $replicated, string $token, bool $practiceSet = false): string
    {
        $data = ['ws' => [$house], 'rs' => $replicated, 'sss' => [$this->fromWriterNode($this->missions->leaderstats())]];

        return "local H = (function()\n".$this->engine()."\nend)()\n"
            ."local Enum = H.Enum\nlocal Vector3 = H.Vector3\nlocal Color3 = H.Color3\n"
            .'H.load('.$this->literal($data).")\n"
            ."H.run(function()\n".($practiceSet ? $this->missions->practiceScenario($id) : $this->missions->scenario($id))."\nend)\n"
            .'H.finish('.$this->literal($token).")\n";
    }

    private function engine(): string
    {
        return $this->engine ??= (string) file_get_contents(dirname(__DIR__, 4).'/resources/luau/roblox-engine.luau');
    }

    /**
     * @return array<string, mixed>
     */
    private function fromDocument(RbxlDocument $document, int $ref): array
    {
        $instance = $document->get($ref) ?? throw new \LogicException('Referent tidak ada.');
        $props = [];
        foreach ($instance['props'] as $name => $value) {
            if ($name === 'Material' && is_int($value)) {
                $value = RobloxMissions::materialNames()[$value] ?? 'Plastic';
            }
            if ($name === 'Name' || $name === 'BrickColor') {
                continue;
            }
            if (is_string($value) && strlen($value) > self::MAX_STRING) {
                $value = substr($value, 0, self::MAX_STRING);
            }
            $props[(string) $name] = $value;
        }

        return [
            'c' => $instance['class'],
            'n' => $instance['name'],
            'p' => $props,
            'a' => $instance['attributes'],
            'k' => array_map(fn (int $child): array => $this->fromDocument($document, $child), $instance['children']),
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function fromWriterNode(array $node): array
    {
        $props = [];
        foreach ((array) $node['props'] as $name => $value) {
            if ($name === 'CFrame' && is_array($value)) {
                $value = ['pos' => $value];
            }
            if ($name === 'Material' && is_int($value)) {
                $value = RobloxMissions::materialNames()[$value] ?? 'Plastic';
            }
            $props[$name] = $value;
        }

        return [
            'c' => $node['class'],
            'n' => $node['name'],
            'p' => $props,
            'a' => $node['attributes'] ?? [],
            'k' => array_map($this->fromWriterNode(...), (array) ($node['children'] ?? [])),
        ];
    }

    /**
     * Literal Luau yang aman: string ditulis sebagai kode byte desimal sehingga tidak bisa keluar dari literal.
     */
    private function literal(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return is_finite($value) ? sprintf('%.17g', $value) : '0';
        }
        if (is_string($value)) {
            return '"'.preg_replace_callback('/./s', static fn (array $m): string => sprintf('\\%03d', ord($m[0])), $value).'"';
        }
        if (is_array($value)) {
            $items = [];
            if (array_is_list($value)) {
                foreach ($value as $item) {
                    $items[] = $this->literal($item);
                }
            } else {
                foreach ($value as $key => $item) {
                    $items[] = '['.$this->literal((string) $key).']='.$this->literal($item);
                }
            }

            return '{'.implode(',', $items).'}';
        }

        return 'nil';
    }
}
