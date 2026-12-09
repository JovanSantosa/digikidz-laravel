<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Services\Arena\Roblox\Rbxl\RbxlProps;

/**
 * Sepuluh rumah misi debugging Roblox Studio (dari mudah ke sulit) plus satu rumah latihan.
 *
 * Setiap rumah dibangun dua kali: versi "starter" yang mengandung bug dan versi "fixed"
 * (kunci jawaban). Skenario uji berupa kode Luau yang berjalan di atas mesin tiruan
 * `resources/luau/roblox-engine.luau`; yang dinilai adalah perilaku, bukan teks kode.
 */
final class RobloxMissions
{
    /**
     * @var list<array<string, string>>
     */
    private const META = [
        [
            'title' => 'Peti Harta', 'titleEn' => 'Treasure chest', 'topic' => 'Event klik', 'level' => 'Mudah', 'slug' => 'Misi01_PetiHarta',
            'goal' => 'Ambil harta karunnya! Klik Peti: angka Treasure di papan nilai (kanan atas layar) harus NAIK 1, lalu Peti menghilang. Sekarang angkanya malah turun.',
            'goalEn' => 'Grab the treasure! Click the Peti: your Treasure number (top right of the screen) must go UP by 1, then the chest disappears. Right now it goes down.',
            'hint' => 'Peti / SkripPeti',
        ],
        [
            'title' => 'Lampu Taman', 'titleEn' => 'Garden lamp', 'topic' => 'Properti dan cahaya', 'level' => 'Mudah', 'slug' => 'Misi02_LampuTaman',
            'goal' => 'Nyalakan lampu taman! Bola harus bersinar terang (Material = Neon), dan lampunya (PointLight di dalam Bola) harus menyala (Enabled) dengan Range paling sedikit 8. Rumah ini tidak punya skrip, jadi periksa jendela Properties.',
            'goalEn' => 'Light up the garden lamp! The Bola must glow (Material = Neon), and its light (the PointLight inside Bola) must be on (Enabled) with a Range of at least 8. There is no script here, so check the Properties window.',
            'hint' => 'Bola (lihat Properties) dan PointLight di dalamnya',
        ],
        [
            'title' => 'Pohon Tumbuh', 'titleEn' => 'Growing tree', 'topic' => 'Vector3', 'level' => 'Mudah', 'slug' => 'Misi03_PohonTumbuh',
            'goal' => 'Buat pohonnya tumbuh ke ATAS! Tekan tombol pada Batang: Batang jadi 2 langkah lebih TINGGI (Size.Y + 2), lebarnya tidak berubah, dan Daun ikut naik 2. Sekarang pohonnya tumbuh ke arah yang salah.',
            'goalEn' => 'Make the tree grow UP! Press the prompt on Batang: Batang must get 2 studs TALLER (Size.Y + 2) without getting wider, and Daun must rise by 2. Right now it grows in the wrong direction.',
            'hint' => 'Batang / SkripBatang',
        ],
        [
            'title' => 'Jembatan Goyang', 'titleEn' => 'Wobbly bridge', 'topic' => 'Properti fisik', 'level' => 'Sedang', 'slug' => 'Misi04_JembatanGoyang',
            'goal' => 'Perbaiki jembatan supaya bisa diseberangi! Semua papan harus Anchored (tidak jatuh) dan CanCollide menyala (bisa diinjak). Periksa SETIAP papan, bukan cuma satu.',
            'goalEn' => 'Fix the bridge so you can cross it! Every plank must be Anchored (does not fall) and have CanCollide on (can be stepped on). Check EVERY plank, not just one.',
            'hint' => 'Jembatan (periksa Properties tiap papan)',
        ],
        [
            'title' => 'Daun Ajaib', 'titleEn' => 'Magic leaf', 'topic' => 'Penghitung dan if/else', 'level' => 'Sedang', 'slug' => 'Misi05_DaunAjaib',
            'goal' => 'Daun ajaib bisa tumbuh! Tiap kali tombol pada Daun ditekan, Daun jadi lebih besar (Size + Vector3.new(1, 1, 1)), tepat 5 kali. Pada tekanan ke-6, Daun berubah jadi Royal blue dan tombolnya mati (Enabled = false).',
            'goalEn' => 'The magic leaf grows! Each time the prompt on Daun is pressed, Daun gets bigger (Size + Vector3.new(1, 1, 1)), exactly 5 times. On the 6th press, Daun turns Royal blue and the prompt turns off (Enabled = false).',
            'hint' => 'Daun / SkripDaun',
        ],
        [
            'title' => 'Koin Emas', 'titleEn' => 'Gold coin', 'topic' => 'Touched dan Humanoid', 'level' => 'Sedang', 'slug' => 'Misi06_KoinEmas',
            'goal' => 'Kumpulkan koin emas! Hanya KARAKTER pemain (yang punya Humanoid) yang boleh mengambilnya. Saat disentuh, angka Koin bertambah 5 dan koinnya hilang. Benda biasa yang menyentuh tidak boleh memberi koin.',
            'goalEn' => 'Collect the gold coin! Only a player CHARACTER (one with a Humanoid) may take it. When touched, your Koin number goes up by 5 and the coin disappears. A plain part touching it must not give coins.',
            'hint' => 'Koin / SkripKoin',
        ],
        [
            'title' => 'Air Mancur Partikel', 'titleEn' => 'Particle fountain', 'topic' => 'ParticleEmitter', 'level' => 'Sedang', 'slug' => 'Misi07_AirMancur',
            'goal' => 'Nyalakan air mancur! Tekan tombol pada Tombol: partikel di Pancuran harus menyala (Enabled = true) dan nilai Rate harus lebih dari 0. Ada bug di skrip dan satu lagi di properti.',
            'goalEn' => 'Turn on the fountain! Press the prompt on Tombol: the particles in Pancuran must turn on (Enabled = true) and Rate must be more than 0. There is one bug in the script and one in a property.',
            'hint' => 'Tombol / SkripTombol dan Pancuran / ParticleEmitter',
        ],
        [
            'title' => 'Dermaga Perahu', 'titleEn' => 'Boat dock', 'topic' => 'Clone dari ReplicatedStorage', 'level' => 'Sulit', 'slug' => 'Misi08_DermagaPerahu',
            'goal' => 'Panggil perahunya! Tekan tombol pada Tombol: satu perahu BARU muncul di Workspace (salinan atau Clone dari ReplicatedStorage). Setiap tekanan menambah tepat satu perahu.',
            'goalEn' => 'Call the boat! Press the prompt on Tombol: one NEW boat appears in Workspace (a Clone from ReplicatedStorage). Each press adds exactly one boat.',
            'hint' => 'Tombol / SkripTombol, dan ReplicatedStorage',
        ],
        [
            'title' => 'Pohon Tebang', 'titleEn' => 'Chopping tree', 'topic' => 'Attribute dan Clone', 'level' => 'Sulit', 'slug' => 'Misi09_PohonTebang',
            'goal' => 'Tebang pohonnya! Tiap kali Pohon diklik, atribut hit naik 1. Klik ke-1 sampai ke-5: Pohon masih ada dan hit = 5. Klik ke-6: Pohon hilang dan KayuMisi09 (dari ReplicatedStorage) muncul di tempat Pohon tadi.',
            'goalEn' => 'Chop the tree! Each click on Pohon raises its hit attribute by 1. Clicks 1 to 5: the tree stays and hit = 5. Click 6: the tree disappears and KayuMisi09 (from ReplicatedStorage) appears where the tree was.',
            'hint' => 'Pohon / SkripPohon (lihat juga Attributes)',
        ],
        [
            'title' => 'Balapan Waktu', 'titleEn' => 'Time race', 'topic' => 'Touched, Attribute, loop', 'level' => 'Sulit', 'slug' => 'Misi10_BalapanWaktu',
            'goal' => 'Balapan melawan waktu! Sentuh Start: angka Waktu mulai dari 0 dan naik 1 tiap detik. Sentuh Finish: waktu berhenti. Balapan berikutnya harus mulai dari 0 lagi.',
            'goalEn' => 'Race against time! Touch Start: your Waktu number starts at 0 and goes up by 1 every second. Touch Finish: the time stops. The next race must start from 0 again.',
            'hint' => 'Start / SkripStart dan Finish / SkripFinish',
        ],
    ];

    /**
     * @var array<string, mixed>
     */
    /** @var array<string, array{0: int, 1: int, 2: int}> */
    private const LEVEL_COLOR = [
        'Mudah' => [70, 175, 95],
        'Sedang' => [235, 150, 45],
        'Sulit' => [220, 75, 90],
        'Latihan' => [80, 140, 235],
    ];

    /** @var array<string, string> */
    private const LEVEL_EN = ['Mudah' => 'EASY', 'Sedang' => 'MEDIUM', 'Sulit' => 'HARD', 'Latihan' => 'PRACTICE'];

    private const PRACTICE_META = [
        'id' => -1, 'title' => 'Tombol Warna', 'titleEn' => 'Colour button', 'topic' => 'BrickColor', 'level' => 'Latihan', 'slug' => 'Latihan_TombolWarna',
        'goal' => 'Latihan: klik Tombol, warnanya harus jadi Lime green. Nama warnanya salah ketik!',
        'goalEn' => 'Practice: click the Tombol and its colour must become Lime green. The colour name has a typo!',
        'hint' => 'Tombol / SkripTombol',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $missions = [];
        foreach (self::META as $index => $meta) {
            $missions[] = ['id' => $index] + $meta;
        }

        return $missions;
    }

    /**
     * @return array<string, mixed>
     */
    public function practice(): array
    {
        return self::PRACTICE_META;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        if ($id === -1) {
            return self::PRACTICE_META;
        }

        return isset(self::META[$id]) ? ['id' => $id] + self::META[$id] : null;
    }

    public function count(): int
    {
        return count(self::META);
    }

    /**
     * Model rumah lengkap: tanah, pagar, papan soal, dan objek misi.
     *
     * @return array<string, mixed>
     */
    public function house(int $id, RobloxPlot $plot, bool $fixed): array
    {
        $meta = $this->find($id) ?? throw new \InvalidArgumentException('Misi tidak dikenal.');
        $objects = match ($id) {
            -1 => $this->practiceObjects($plot, $fixed),
            0 => $this->chest($plot, $fixed),
            1 => $this->lamp($plot, $fixed),
            2 => $this->tree($plot, $fixed),
            3 => $this->bridge($plot, $fixed),
            4 => $this->leaf($plot, $fixed),
            5 => $this->coin($plot, $fixed),
            6 => $this->fountain($plot, $fixed),
            7 => $this->dock($plot, $fixed),
            8 => $this->chopTree($plot, $fixed),
            9 => $this->race($plot, $fixed),
        };

        $color = self::LEVEL_COLOR[$meta['level']];
        $children = [
            RobloxNodes::decor('Tanah', $plot->pos(0, 0.1, 0), [RobloxPlot::SIZE, 0.2, RobloxPlot::SIZE], [88, 150, 72], 'Grass'),
            RobloxNodes::node('Folder', 'Pagar', [], RobloxScenery::fence($plot)),
            RobloxNodes::node('Folder', 'Hiasan', [], [
                ...RobloxScenery::plot($plot, max(0, $id)),
                ...$this->entrancePath($plot),
            ]),
            ...$this->signs($id, $meta, $plot, $color),
            ...$objects,
        ];

        return RobloxNodes::node('Model', (string) $meta['slug'], [], $children);
    }

    /**
     * Objek yang disimpan di ReplicatedStorage untuk misi 8 dan 9.
     *
     * @return list<array<string, mixed>>
     */
    public function replicated(): array
    {
        return [
            RobloxNodes::part('PerahuMisi08', [0.0, 1.0, 0.0], [6.0, 2.0, 12.0], [124, 92, 70], 'WoodPlanks'),
            RobloxNodes::part('KayuMisi09', [0.0, 1.0, 0.0], [5.0, 1.5, 1.5], [150, 100, 55], 'Wood'),
        ];
    }

    /**
     * Skrip resmi pembuat leaderstats; selalu dijalankan penilai dari server.
     *
     * @return array<string, mixed>
     */
    public function leaderstats(): array
    {
        return RobloxNodes::script('Leaderstats', <<<'LUA'
-- Skrip resmi: membuat leaderstats untuk setiap pemain. Jangan diubah.
game.Players.PlayerAdded:Connect(function(player)
	local leaderstats = Instance.new("Folder")
	leaderstats.Name = "leaderstats"
	leaderstats.Parent = player

	for _, nama in ipairs({ "Treasure", "Koin", "Waktu" }) do
		local nilai = Instance.new("IntValue")
		nilai.Name = nama
		nilai.Value = 0
		nilai.Parent = leaderstats
	end
end)
LUA);
    }

    /**
     * Kode uji Luau untuk satu misi. Berjalan setelah dunia dimuat; `H` adalah harness mesin.
     */
    public function scenario(int $id): string
    {
        return match ($id) {
            -1 => <<<'LUA'
H.boot()
local tombol = H.need(H.house(), "Tombol")
H.click(tombol)
H.advance(0.1)
H.check(string.lower(tombol.BrickColor.Name) == "lime green", "Setelah diklik, Tombol harus berwarna Lime green.")
LUA,
            0 => <<<'LUA'
H.boot()
local peti = H.need(H.house(), "Peti")
local player = H.player()
H.click(peti)
H.advance(1)
H.check(player.leaderstats.Treasure.Value == 1, "Setelah Peti diklik, Treasure harus menjadi 1.")
H.check(not H.alive(peti), "Setelah diklik, Peti harus hilang (Destroy).")
LUA,
            1 => <<<'LUA'
H.boot()
local bola = H.need(H.house(), "Bola")
local light = bola:FindFirstChildOfClass("PointLight")
H.check(light ~= nil, "Bola harus punya PointLight.")
if light then
	H.check(light.Enabled == true, "PointLight harus menyala (Enabled = true).")
	H.check(light.Range >= 8, "Range PointLight minimal 8.")
end
H.check(bola.Material == Enum.Material.Neon, "Material Bola harus Neon.")
LUA,
            2 => <<<'LUA'
H.boot()
local house = H.house()
local batang, daun = H.need(house, "Batang"), H.need(house, "Daun")
local size0, daunY0 = batang.Size, daun.Position.Y
H.trigger(batang)
H.advance(0.1)
H.check(math.abs(batang.Size.Y - (size0.Y + 2)) < 0.01, "Batang harus bertambah tinggi 2 stud (Size.Y + 2).")
H.check(math.abs(batang.Size.X - size0.X) < 0.01 and math.abs(batang.Size.Z - size0.Z) < 0.01, "Lebar Batang (X dan Z) tidak boleh berubah.")
H.check(math.abs(daun.Position.Y - (daunY0 + 2)) < 0.01, "Daun harus naik 2 stud mengikuti ujung Batang.")
LUA,
            3 => <<<'LUA'
H.boot()
local jembatan = H.need(H.house(), "Jembatan")
local count = 0
for _, part in ipairs(H.descendants(jembatan)) do
	if part:IsA("BasePart") then
		count += 1
		H.check(part.Anchored, part.Name .. " harus Anchored.")
		H.check(part.CanCollide, part.Name .. " harus CanCollide.")
	end
end
H.check(count >= 5, "Jembatan harus tetap punya semua papannya.")
LUA,
            4 => <<<'LUA'
H.boot()
local daun = H.need(H.house(), "Daun")
local prompt = H.need(daun, "ProximityPrompt")
local x0 = daun.Size.X
for _ = 1, 5 do
	H.trigger(prompt)
	H.advance(0.1)
end
H.check(math.abs(daun.Size.X - (x0 + 5)) < 0.01, "Setelah 5 kali ditekan, Daun harus tumbuh 5 kali (Size.X + 5).")
H.check(prompt.Enabled, "Prompt belum boleh nonaktif sebelum penekanan ke-6.")
H.trigger(prompt)
H.advance(0.1)
H.check(string.lower(daun.BrickColor.Name) == "royal blue", "Penekanan ke-6: Daun harus berwarna Royal blue.")
H.check(prompt.Enabled == false, "Penekanan ke-6: Prompt harus dinonaktifkan.")
LUA,
            5 => <<<'LUA'
H.boot()
local koin = H.need(H.house(), "Koin")
local player = H.player()
local benda = H.newPart("BendaBiasa")
H.touch(koin, benda)
H.advance(0.1)
H.check(H.alive(koin) and player.leaderstats.Koin.Value == 0, "Benda biasa yang menyentuh Koin tidak boleh memberi koin.")
H.touch(koin, H.character().LeftFoot)
H.advance(0.1)
H.check(player.leaderstats.Koin.Value == 5, "Karakter menyentuh Koin: nilai Koin pemain harus 5.")
H.check(not H.alive(koin), "Koin harus hilang setelah diambil.")
LUA,
            6 => <<<'LUA'
H.boot()
local house = H.house()
local tombol = H.need(house, "Tombol")
local emitter = H.need(house, "ParticleEmitter")
H.trigger(tombol)
H.advance(0.1)
H.check(emitter.Enabled, "Setelah Tombol ditekan, ParticleEmitter harus menyala (Enabled = true).")
H.check(emitter.Rate > 0, "Rate ParticleEmitter harus lebih dari 0.")
LUA,
            7 => <<<'LUA'
H.boot()
local tombol = H.need(H.house(), "Tombol")
local ws = H.workspace()
local before = H.countIn(ws)
H.trigger(tombol)
H.advance(0.1)
H.check(H.countIn(ws) == before + 1, "Setelah Tombol ditekan, harus ada tepat 1 perahu baru di Workspace.")
local kids = ws:GetChildren()
local newest = kids[#kids]
local fromStorage = false
for _, template in ipairs(H.replicated():GetChildren()) do
	if template.Name == newest.Name then
		fromStorage = true
	end
end
H.check(fromStorage, "Objek baru di Workspace harus salinan (Clone) dari objek di ReplicatedStorage.")
LUA,
            8 => <<<'LUA'
H.boot()
local pohon = H.need(H.house(), "Pohon")
local pos0 = pohon.Position
for _ = 1, 5 do
	H.click(pohon)
	H.advance(0.1)
end
H.check(H.alive(pohon), "Setelah 5 klik, Pohon belum boleh hilang.")
H.check(pohon:GetAttribute("hit") == 5, "Setelah 5 klik, atribut hit harus bernilai 5.")
H.click(pohon)
H.advance(0.1)
H.check(not H.alive(pohon), "Klik ke-6: Pohon harus hilang.")
local kayu = H.workspace():FindFirstChild("KayuMisi09", true)
H.check(kayu ~= nil, "Klik ke-6: KayuMisi09 harus muncul di Workspace.")
if kayu then
	H.check((kayu.Position - pos0).Magnitude < 1, "KayuMisi09 harus muncul di posisi Pohon.")
end
LUA,
            9 => <<<'LUA'
H.boot()
local house = H.house()
local start, finish = H.need(house, "Start"), H.need(house, "Finish")
local player = H.player()
local foot = H.character().LeftFoot
H.touch(start, foot)
H.advance(3.5)
H.check(player.leaderstats.Waktu.Value == 3, "Setelah menyentuh Start dan 3 detik berlalu, Waktu harus 3.")
H.touch(finish, foot)
H.advance(3.5)
H.check(player.leaderstats.Waktu.Value == 3, "Setelah menyentuh Finish, Waktu harus berhenti bertambah.")
H.touch(start, foot)
H.advance(2.5)
H.check(player.leaderstats.Waktu.Value == 2, "Balapan berikutnya: Waktu harus mulai lagi dari 0 (2 detik = 2).")
LUA,
            default => throw new \InvalidArgumentException('Misi tidak dikenal.'),
        };
    }

    /**
     * @return array<int, string>
     */
    public static function materialNames(): array
    {
        return array_flip(RbxlProps::MATERIAL);
    }

    /**
     * Mengganti penanda @@n@@ pada templat dengan pasangan [starter, solusi].
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function code(string $template, bool $fixed, array $pairs = []): string
    {
        foreach ($pairs as $index => $pair) {
            $template = str_replace('@@'.($index + 1).'@@', $fixed ? $pair[1] : $pair[0], $template);
        }

        return $template;
    }

    /**
     * Papan soal (dengan pita tingkat kesulitan) dan tiang penyangganya.
     *
     * @param  array<string, mixed>  $meta
     * @param  array{0: int, 1: int, 2: int}  $color
     * @return list<array<string, mixed>>
     */
    private function signs(int $id, array $meta, RobloxPlot $plot, array $color): array
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_NOQUOTES);
        $number = $id === -1 ? 'LATIHAN' : sprintf('MISI %02d', $id + 1);
        $accent = sprintf('#%02X%02X%02X', ...$color);
        $text = '<font size="64" color="#FFD54A"><b>'.$number.'</b></font>'.'
'
            .'<font size="50"><b>'.$e((string) $meta['title']).'</b></font>'.'

'
            .'<font color="#7FE3FF"><b>TUGASMU</b></font>'.'
'
            .$e((string) $meta['goal']).'

'
            .'<font color="#FFB86B"><b>CARI DI SINI</b></font>'.'
'
            .$e('Workspace / '.$meta['slug'].' / '.$meta['hint']).'

'
            .'<font size="26" color="#C3C3E6"><b>English:</b> '.$e((string) $meta['goalEn']).'</font>';

        $banner = $id === -1 ? 'LATIHAN  -  PRACTICE' : mb_strtoupper((string) $meta['level']).'  -  '.self::LEVEL_EN[$meta['level']];

        return [
            RobloxNodes::panel('Papan', $plot->pos(0, 9.5, -17.5), [22.0, 16.0, 0.6], $plot->boardFace(), $text, [26, 22, 64], [255, 255, 255], 34, 'Left', 'Top'),
            RobloxNodes::panel('PitaPapan', $plot->pos(0, 18.4, -17.5), [22.0, 2.0, 0.8], $plot->boardFace(), '<b>'.$banner.'</b>', $color, [255, 255, 255], null, 'Center', 'Center'),
            RobloxNodes::decor('TiangPapanKiri', $plot->pos(-8, 1.5, -17.5), [1.2, 3.0, 1.2], [90, 60, 40], 'Wood'),
            RobloxNodes::decor('TiangPapanKanan', $plot->pos(8, 1.5, -17.5), [1.2, 3.0, 1.2], [90, 60, 40], 'Wood'),
            RobloxNodes::decor('BingkaiPapanBawah', $plot->pos(0, 1.4, -17.5), [22.6, 0.8, 0.9], $color, 'SmoothPlastic'),
        ];
    }

    /**
     * Jalan setapak batu dari trotoar ke dalam petak, lewat celah di sisi kanan papan.
     *
     * @return list<array<string, mixed>>
     */
    private function entrancePath(RobloxPlot $plot): array
    {
        $stone = [168, 164, 156];
        $nodes = [RobloxNodes::decor('HiasJalanMasuk', $plot->pos(14.5, 0.22, -22.0), [4.6, 0.12, 6.4], $stone, 'Cobblestone', ['CanCollide' => false])];
        foreach ([-14.0, -9.0, -4.0] as $i => $depth) {
            $nodes[] = RobloxNodes::decor('HiasBatuInjak'.($i + 1), $plot->pos(14.5, 0.24, $depth), [3.2, 0.12, 3.2], $stone, 'Cobblestone', ['CanCollide' => false]);
        }

        return $nodes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function practiceObjects(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Latihan: ubah warna Tombol saat diklik.
local tombol = script.Parent
local detektor = tombol.ClickDetector

detektor.MouseClick:Connect(function(player)
	tombol.BrickColor = BrickColor.new("@@1@@")
end)
LUA, $fixed, [['Lime Gren', 'Lime green']]);

        return [
            RobloxNodes::part('Tombol', $plot->pos(0, 2.2, 6), [4.0, 4.0, 1.0], [240, 240, 240], 'SmoothPlastic', [], [
                RobloxNodes::node('ClickDetector', 'ClickDetector', ['MaxActivationDistance' => 32.0]),
                RobloxNodes::script('SkripTombol', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chest(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 1: klik Peti untuk mengambil harta.
local peti = script.Parent
local detektor = peti.ClickDetector

detektor.MouseClick:Connect(function(player)
	local treasure = player.leaderstats.Treasure
	treasure.Value = treasure.Value @@1@@ 1
	peti:Destroy()
end)
LUA, $fixed, [['-', '+']]);

        return [
            RobloxNodes::part('Peti', $plot->pos(0, 1.7, 6), [4.0, 3.0, 3.0], [140, 95, 50], 'Wood', [], [
                RobloxNodes::node('ClickDetector', 'ClickDetector', ['MaxActivationDistance' => 32.0]),
                RobloxNodes::script('SkripPeti', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lamp(RobloxPlot $plot, bool $fixed): array
    {
        $light = RobloxNodes::node('PointLight', 'PointLight', [
            'Enabled' => $fixed,
            'Range' => $fixed ? 14.0 : 4.0,
            'Brightness' => 2.0,
            'Color' => [1.0, 0.9, 0.5],
        ]);

        return [
            RobloxNodes::decor('Tiang', $plot->pos(0, 5.1, 6), [1.0, 10.0, 1.0], [80, 80, 90], 'Metal'),
            RobloxNodes::part('Bola', $plot->pos(0, 11.6, 6), [3.0, 3.0, 3.0], [255, 235, 140], $fixed ? 'Neon' : 'Plastic', [], [$light]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tree(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 3: siram pohon supaya batangnya bertambah tinggi.
local batang = script.Parent
local daun = batang.Parent.Daun
local prompt = batang.ProximityPrompt

prompt.Triggered:Connect(function(player)
	batang.Size = batang.Size + Vector3.new(@@1@@)
	batang.Position = batang.Position + Vector3.new(0, 1, 0)
	daun.Position = daun.Position + Vector3.new(0, 2, 0)
end)
LUA, $fixed, [['2, 0, 0', '0, 2, 0']]);

        return [
            RobloxNodes::part('Batang', $plot->pos(0, 3.2, 8), [2.0, 6.0, 2.0], [110, 75, 45], 'Wood', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Siram', 'ObjectText' => 'Pohon', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripBatang', $source),
            ]),
            RobloxNodes::part('Daun', $plot->pos(0, 8.3, 8), [8.0, 4.0, 8.0], [70, 160, 70], 'Grass'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bridge(RobloxPlot $plot, bool $fixed): array
    {
        $planks = [];
        foreach ([-12, -6, 0, 6, 12] as $index => $dx) {
            $broken = ! $fixed && in_array($index, [1, 3], true);
            $noCollide = ! $fixed && $index === 2;
            $planks[] = RobloxNodes::part('Papan'.($index + 1), $plot->pos($dx, 1.5, 6), [5.8, 0.6, 10.0], [150, 105, 60], 'WoodPlanks', [
                'Anchored' => ! $broken,
                'CanCollide' => ! $noCollide,
            ]);
        }

        return [
            RobloxNodes::decor('Sungai', $plot->pos(0, 0.3, 6), [34.0, 0.2, 10.0], [60, 130, 200], 'Glass', ['CanCollide' => false, 'Transparency' => 0.3]),
            RobloxNodes::node('Model', 'Jembatan', [], $planks),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaf(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 5: siram daun 5 kali, penyiraman ke-6 mengubah warna dan menonaktifkan prompt.
local daun = script.Parent
local prompt = daun.ProximityPrompt

local klik = 0
local maksimal_klik = 5

prompt.Triggered:Connect(function(player)
	if klik < maksimal_klik@@1@@ then
		klik = klik + 1
		daun.Size = daun.Size + Vector3.new(1, 1, 1)
	else
		daun.BrickColor = BrickColor.new("@@2@@")
		prompt.Enabled = false
	end
end)
LUA, $fixed, [[' - 1', ''], ['Royal Blu', 'Royal blue']]);

        return [
            RobloxNodes::decor('Batang', $plot->pos(0, 4.2, 6), [2.0, 8.0, 2.0], [110, 75, 45], 'Wood'),
            RobloxNodes::part('Daun', $plot->pos(0, 10.7, 6), [7.0, 5.0, 7.0], [70, 160, 70], 'Grass', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Siram', 'ObjectText' => 'Daun', 'MaxActivationDistance' => 12.0]),
                RobloxNodes::script('SkripDaun', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function coin(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 6: karakter yang menyentuh koin mendapat 5 Koin.
local koin = script.Parent

koin.Touched:Connect(function(hit)@@1@@
	local player = game.Players:GetPlayerFromCharacter(hit.Parent)
	player.leaderstats.@@2@@.Value = player.leaderstats.@@2@@.Value + 5
	koin:Destroy()
end)
LUA, $fixed, [
            ['', "\n\tif not hit.Parent:FindFirstChild(\"Humanoid\") then\n\t\treturn\n\tend\n"],
            ['Coin', 'Koin'],
        ]);

        return [
            RobloxNodes::decor('Alas', $plot->pos(0, 0.7, 6), [6.0, 1.0, 6.0], [120, 120, 130], 'Concrete'),
            RobloxNodes::part('Koin', $plot->pos(0, 2.8, 6), [3.0, 3.0, 1.0], [255, 200, 40], 'Neon', ['CanCollide' => false], [
                RobloxNodes::script('SkripKoin', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fountain(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 7: tombol menyalakan air mancur.
local tombol = script.Parent
local prompt = tombol.ProximityPrompt
local emitter = tombol.Parent.Pancuran.ParticleEmitter

prompt.Triggered:Connect(function(player)
	emitter.Enabled = @@1@@
end)
LUA, $fixed, [['false', 'true']]);

        return [
            RobloxNodes::part('Pancuran', $plot->pos(0, 1.7, 8), [6.0, 3.0, 6.0], [150, 150, 160], 'Concrete', [], [
                RobloxNodes::node('ParticleEmitter', 'ParticleEmitter', ['Enabled' => false, 'Rate' => $fixed ? 25.0 : 0.0]),
            ]),
            RobloxNodes::part('Tombol', $plot->pos(-8, 1.3, 3), [2.0, 2.0, 2.0], [220, 60, 60], 'SmoothPlastic', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Nyalakan', 'ObjectText' => 'Air mancur', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripTombol', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dock(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 8: tombol memanggil perahu dari ReplicatedStorage.
local ReplicatedStorage = game:GetService("ReplicatedStorage")
local tombol = script.Parent
local prompt = tombol.ProximityPrompt

prompt.Triggered:Connect(function(player)
	local perahu = ReplicatedStorage.@@1@@:Clone()
	perahu.Position = tombol.Position + Vector3.new(0, 3, 15)@@2@@
end)
LUA, $fixed, [['Kapal', 'PerahuMisi08'], ['', "\n\tperahu.Parent = workspace"]]);

        return [
            RobloxNodes::decor('Air', $plot->pos(0, 0.3, 11), [38.0, 0.2, 14.0], [60, 130, 200], 'Glass', ['CanCollide' => false, 'Transparency' => 0.3]),
            RobloxNodes::decor('Dermaga', $plot->pos(0, 0.7, 2), [30.0, 1.0, 6.0], [140, 100, 60], 'WoodPlanks'),
            RobloxNodes::part('Tombol', $plot->pos(-10, 2.2, 4), [2.0, 4.0, 2.0], [240, 160, 40], 'SmoothPlastic', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Panggil perahu', 'ObjectText' => 'Dermaga', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripTombol', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chopTree(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 9: tebang pohon. Klik ke-6 menumbangkan pohon dan memunculkan kayu.
local ReplicatedStorage = game:GetService("ReplicatedStorage")
local pohon = script.Parent
local detektor = pohon.ClickDetector
local batas = 5

detektor.MouseClick:Connect(function(player)
	local hit = pohon:GetAttribute("@@1@@")
	hit = hit + 1
	pohon:SetAttribute("hit", hit)

	if hit @@2@@ batas then
		local kayu = ReplicatedStorage.KayuMisi09:Clone()
		kayu.Position = pohon.Position
		kayu.Parent = workspace
		pohon:Destroy()
	end
end)
LUA, $fixed, [['Hit', 'hit'], ['<', '>']]);

        $pohon = RobloxNodes::part('Pohon', $plot->pos(0, 5.2, 6), [3.0, 10.0, 3.0], [110, 75, 45], 'Wood', [], [
            RobloxNodes::node('ClickDetector', 'ClickDetector', ['MaxActivationDistance' => 32.0]),
            RobloxNodes::script('SkripPohon', $source),
        ]);
        $pohon['attributes'] = ['hit' => 0];

        return [$pohon];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function race(RobloxPlot $plot, bool $fixed): array
    {
        $startSource = $this->code(<<<'LUA'
-- Misi 10: menyentuh Start memulai timer.
local start = script.Parent
local Players = game:GetService("Players")

start.Touched:Connect(function(hit)
	local player = Players:GetPlayerFromCharacter(hit.Parent)
	if player and not player:GetAttribute("balapan") then
		player:SetAttribute("balapan", true)@@1@@
		while player:GetAttribute("balapan") do
			wait(1)
			if player:GetAttribute("balapan") then
				player.leaderstats.Waktu.Value += 1
			end
		end
	end
end)
LUA, $fixed, [['', "\n\t\tplayer.leaderstats.Waktu.Value = 0"]]);

        $finishSource = $this->code(<<<'LUA'
-- Misi 10: menyentuh Finish menghentikan timer.
local finish = script.Parent
local Players = game:GetService("Players")

finish.Touched:Connect(function(hit)
	local player = Players:GetPlayerFromCharacter(hit.Parent)
	if player then
		player:SetAttribute(@@1@@)
	end
end)
LUA, $fixed, [['"start", true', '"balapan", false']]);

        return [
            RobloxNodes::part('Start', $plot->pos(-12, 0.5, 0), [8.0, 0.6, 8.0], [60, 200, 90], 'Neon', ['CanCollide' => false], [
                RobloxNodes::script('SkripStart', $startSource),
            ]),
            RobloxNodes::part('Finish', $plot->pos(12, 0.5, 0), [8.0, 0.6, 8.0], [240, 240, 240], 'SmoothPlastic', ['CanCollide' => false], [
                RobloxNodes::script('SkripFinish', $finishSource),
            ]),
        ];
    }
}
