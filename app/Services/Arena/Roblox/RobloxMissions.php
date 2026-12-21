<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Services\Arena\Roblox\Rbxl\RbxlProps;

/**
 * Sepuluh rumah misi debugging Roblox Studio (sesuai dokumen soal) plus satu rumah latihan.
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
            'title' => 'Mengumpulkan Peti', 'titleEn' => 'Collecting Chests', 'slug' => 'Misi01_KumpulPeti',
            'goal' => 'Setiap kali pemain mengambil peti, jumlah peti di leaderstats harus bertambah 1.',
            'goalEn' => 'Every time the player collects a chest, the chest count in leaderstats must increase by 1.',
            'hint' => 'Peti / SkripPeti',
        ],
        [
            'title' => 'Memperbaiki Obby', 'titleEn' => 'Fixing the Obby', 'slug' => 'Misi02_ObbyJatuh',
            'goal' => 'Beberapa platform pada Obby jatuh sehingga pemain tidak bisa melewatinya. Perbaiki semua platform agar pemain bisa menyelesaikan Obby.',
            'goalEn' => 'Some platforms in the Obby are falling, making it impossible for the player to cross them. Fix all the platforms so the player can complete the Obby.',
            'hint' => 'Obby (periksa Properties tiap platform)',
        ],
        [
            'title' => 'Memperbaiki Obby', 'titleEn' => 'Fixing the Obby', 'slug' => 'Misi03_ObbyBerdiri',
            'goal' => 'Part di Obby sudah tidak jatuh, tetapi karakter masih belum dapat berdiri dan berjalan di atas Part tersebut.',
            'goalEn' => 'The Part in the Obby no longer falls, but the character still cannot stand or walk on it.',
            'hint' => 'Obby (periksa Properties tiap Part)',
        ],
        [
            'title' => 'Menumbuhkan Pohon', 'titleEn' => 'Growing a Tree', 'slug' => 'Misi04_TumbuhPohon',
            'goal' => 'Saat pemain mendekati pohon, Proximity Prompt harus muncul. Ketika pemain mengaktifkannya, pohon harus tumbuh.',
            'goalEn' => 'When the player approaches the tree, the ProximityPrompt must appear. When the player activates it, the tree must grow.',
            'hint' => 'Batang / ProximityPrompt dan SkripBatang',
        ],
        [
            'title' => 'Mengubah Material', 'titleEn' => 'Changing Materials', 'slug' => 'Misi05_UbahMaterial',
            'goal' => 'Gunakan Script untuk mengubah warna part menjadi Lime Green dan Material menjadi neon',
            'goalEn' => 'Use a Script to change the part\'s color to Lime Green and its material to Neon.',
            'hint' => 'Balok / SkripBalok',
        ],
        [
            'title' => 'Menyalakan Lampu', 'titleEn' => 'Turning On the Light', 'slug' => 'Misi06_NyalakanLampu',
            'goal' => "Saat ini lampu masih padam. Buat lampu menyala terang dengan pengaturan berikut.\n• Material bohlam → Neon\n• Brightness → 8",
            'goalEn' => "The light is currently off. Make the light shine brightly using the following settings.\n• Light bulb material → Neon\n• Brightness → 8",
            'hint' => 'Bohlam (lihat Properties) dan PointLight di dalamnya',
        ],
        [
            'title' => 'Mengubah Warna Daun', 'titleEn' => 'Changing the Leaf Color', 'slug' => 'Misi07_WarnaDaun',
            'goal' => 'Pemain harus mengaktifkan Proximity Prompt pada daun sebanyak 6 kali. Tepat pada aktivasi ke-6, warna daun harus berubah menjadi Royal Blue.',
            'goalEn' => 'The player must activate the leaf\'s ProximityPrompt 6 times. On the 6th activation, the leaf must change to Royal Blue.',
            'hint' => 'Daun / SkripDaun',
        ],
        [
            'title' => 'Tombol Keamanan', 'titleEn' => 'Security Button', 'slug' => 'Misi08_TombolKeamanan',
            'goal' => 'Saat tombol keamanan ditekan, lampu indikator harus berubah menjadi hijau dan pagar laser harus menghilang',
            'goalEn' => 'When the security button is pressed, the indicator light must turn green and the laser barrier must disappear',
            'hint' => 'Tombol / SkripTombol',
        ],
        [
            'title' => 'Perbaiki Action Text', 'titleEn' => 'Fix the Action Text', 'slug' => 'Misi09_ActionText',
            'goal' => 'ActionText pada ProximityPrompt harus berubah sesuai kondisi tombol. Saat tombol dalam kondisi ON, ActionText harus menampilkan “OFF”. Saat tombol dalam kondisi OFF, ActionText harus menampilkan “ON”.',
            'goalEn' => 'The ActionText on the ProximityPrompt must change based on the button’s current state. When the button is ON, the ActionText must display “OFF”. When the button is OFF, the ActionText must display “ON”.',
            'hint' => 'Saklar / SkripSaklar',
        ],
        [
            'title' => 'Kill Brick', 'titleEn' => 'Kill Brick', 'slug' => 'Misi10_KillBrick',
            'goal' => 'Setiap kali karakter menyentuh Kill Brick, karakter tidak langsung mati, tetapi Health harus berkurang 50 HP.',
            'goalEn' => 'Each time the character touches the Kill Brick, their Health must decrease by 50 HP instead of dying instantly.',
            'hint' => 'KillBrick / SkripKillBrick',
        ],
    ];

    /** @var array{0: int, 1: int, 2: int} */
    private const ACCENT = [112, 70, 210];

    private const PRACTICE_META = [
        'id' => -1, 'title' => 'Tombol Warna', 'titleEn' => 'Colour button', 'slug' => 'Latihan_TombolWarna',
        'goal' => 'Latihan: klik Tombol, warnanya harus jadi Lime green. Nama warnanya salah ketik!',
        'goalEn' => 'Practice: click the Tombol and its colour must become Lime green. The colour name has a typo!',
        'hint' => 'Tombol / SkripTombol',
    ];

    /**
     * Tiga soal latihan sangat sederhana untuk sesi latihan (bukan lomba).
     *
     * @var list<array<string, string>>
     */
    private const PRACTICE_SET = [
        [
            'title' => 'Ubah Warna', 'titleEn' => 'Change the Colour', 'slug' => 'Latihan1_UbahWarna',
            'goal' => 'Saat Tombol disentuh, Balok harus berubah menjadi warna Really red (merah menyala).',
            'goalEn' => 'When the Tombol is touched, the Balok must turn Really red.',
            'hint' => 'Tombol / SkripTombol',
        ],
        [
            'title' => 'Platform Tidak Jatuh', 'titleEn' => 'The Platform Must Not Fall', 'slug' => 'Latihan2_PlatformDiam',
            'goal' => 'Platform jatuh ke bawah saat permainan dimulai. Perbaiki agar Platform tetap diam di tempatnya.',
            'goalEn' => 'The Platform falls down when the game starts. Fix it so the Platform stays in place.',
            'hint' => 'Platform (periksa Properties)',
        ],
        [
            'title' => 'Lampu Menyala', 'titleEn' => 'Light It Up', 'slug' => 'Latihan3_LampuMenyala',
            'goal' => 'Lampu masih terlihat biasa saja. Ubah Material Bohlam menjadi Neon supaya menyala.',
            'goalEn' => 'The light still looks plain. Change the Bohlam Material to Neon so it glows.',
            'hint' => 'Bohlam (periksa Properties)',
        ],
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function practiceSet(): array
    {
        $missions = [];
        foreach (self::PRACTICE_SET as $index => $meta) {
            $missions[] = ['id' => $index] + $meta;
        }

        return $missions;
    }

    /**
     * Rumah latihan nomor $index (0 sampai 2).
     *
     * @return array<string, mixed>
     */
    public function practiceHouse(int $index, RobloxPlot $plot, bool $fixed): array
    {
        $meta = ['id' => $index] + (self::PRACTICE_SET[$index] ?? throw new \InvalidArgumentException('Soal latihan tidak dikenal.'));
        $objects = match ($index) {
            0 => $this->practiceColour($plot, $fixed),
            1 => $this->practicePlatform($plot, $fixed),
            default => $this->practiceLamp($plot, $fixed),
        };

        return $this->assembleHouse($index, $meta, $plot, $objects, true);
    }

    /**
     * Kode uji Luau untuk soal latihan nomor $index.
     */
    public function practiceScenario(int $index): string
    {
        return match ($index) {
            0 => <<<'LUA'
H.boot()
local house = H.house()
local tombol, balok = H.need(house, "Tombol"), H.need(house, "Balok")
H.touch(tombol, H.character().LeftFoot)
H.advance(0.2)
H.check(string.lower(balok.BrickColor.Name) == "really red", "Setelah Tombol disentuh, Balok harus berwarna Really red (merah menyala).")
LUA,
            1 => <<<'LUA'
H.boot()
local platform = H.need(H.house(), "Platform")
local y0 = platform.Position.Y
H.advance(2)
H.check(platform.Anchored, "Platform harus Anchored supaya tidak jatuh.")
H.check(math.abs(platform.Position.Y - y0) < 0.1, "Platform tidak boleh bergerak turun.")
LUA,
            default => <<<'LUA'
H.boot()
local bohlam = H.need(H.house(), "Bohlam")
H.check(bohlam.Material == Enum.Material.Neon, "Material Bohlam harus menjadi Neon.")
LUA,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPractice(int $index): ?array
    {
        return isset(self::PRACTICE_SET[$index]) ? ['id' => $index] + self::PRACTICE_SET[$index] : null;
    }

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
            1 => $this->fallingObby($plot, $fixed),
            2 => $this->solidObby($plot, $fixed),
            3 => $this->tree($plot, $fixed),
            4 => $this->material($plot, $fixed),
            5 => $this->lamp($plot, $fixed),
            6 => $this->leaf($plot, $fixed),
            7 => $this->security($plot, $fixed),
            8 => $this->actionText($plot, $fixed),
            9 => $this->killBrick($plot, $fixed),
        };

        return $this->assembleHouse($id, $meta, $plot, $objects, false);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array<string, mixed>>  $objects
     * @return array<string, mixed>
     */
    private function assembleHouse(int $id, array $meta, RobloxPlot $plot, array $objects, bool $practiceSet): array
    {
        $color = self::ACCENT;
        $children = [
            RobloxNodes::decor('Tanah', $plot->pos(0, 0.1, 0), [RobloxPlot::SIZE, 0.2, RobloxPlot::SIZE], [88, 150, 72], 'Grass'),
            RobloxNodes::node('Folder', 'Pagar', [], RobloxScenery::fence($plot)),
            RobloxNodes::node('Folder', 'Hiasan', [], [
                ...RobloxScenery::plot($plot, max(0, $id)),
                ...$this->entrancePath($plot),
            ]),
            ...$this->signs($id, $meta, $plot, $color, $practiceSet),
            ...$objects,
        ];

        return RobloxNodes::node('Model', (string) $meta['slug'], [], $children);
    }

    /**
     * Objek yang disimpan di ReplicatedStorage: kesepuluh misi tidak memakainya.
     *
     * @return list<array<string, mixed>>
     */
    public function replicated(): array
    {
        return [];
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

	for _, nama in ipairs({ "Peti" }) do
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
H.check(player.leaderstats.Peti.Value == 1, "Setelah Peti diambil, jumlah Peti di leaderstats harus bertambah 1 (menjadi 1).")
H.check(not H.alive(peti), "Setelah diambil, Peti harus hilang (Destroy).")
LUA,
            1 => <<<'LUA'
H.boot()
local obby = H.need(H.house(), "Obby")
local count = 0
for _, part in ipairs(H.descendants(obby)) do
	if part:IsA("BasePart") then
		count += 1
		H.check(part.Anchored, part.Name .. " harus Anchored supaya tidak jatuh.")
	end
end
H.check(count >= 6, "Obby harus tetap punya semua platformnya.")
LUA,
            2 => <<<'LUA'
H.boot()
local obby = H.need(H.house(), "Obby")
local count = 0
for _, part in ipairs(H.descendants(obby)) do
	if part:IsA("BasePart") then
		count += 1
		H.check(part.Anchored, part.Name .. " harus tetap Anchored.")
		H.check(part.CanCollide, part.Name .. " harus CanCollide supaya karakter bisa berdiri di atasnya.")
	end
end
H.check(count >= 6, "Obby harus tetap punya semua part-nya.")
LUA,
            3 => <<<'LUA'
H.boot()
local house = H.house()
local batang, daun = H.need(house, "Batang"), H.need(house, "Daun")
local prompt = H.need(batang, "ProximityPrompt")
H.check(prompt.Enabled == true, "ProximityPrompt harus menyala (Enabled = true) supaya muncul saat pemain mendekat.")
H.check(prompt.MaxActivationDistance > 0, "MaxActivationDistance harus lebih dari 0.")
local tinggi0, daunY0 = batang.Size.Y, daun.Position.Y
H.trigger(batang)
H.advance(0.1)
H.check(batang.Size.Y > tinggi0 + 0.01, "Setelah prompt diaktifkan, Batang harus bertambah tinggi (pohon tumbuh).")
H.check(daun.Position.Y > daunY0 + 0.01, "Daun harus naik mengikuti pohon yang tumbuh.")
LUA,
            4 => <<<'LUA'
H.boot()
local balok = H.need(H.house(), "Balok")
H.advance(0.1)
H.check(string.lower(balok.BrickColor.Name) == "lime green", "Warna Balok harus menjadi Lime green.")
H.check(balok.Material == Enum.Material.Neon, "Material Balok harus menjadi Neon.")
LUA,
            5 => <<<'LUA'
H.boot()
local bohlam = H.need(H.house(), "Bohlam")
local light = bohlam:FindFirstChildOfClass("PointLight")
H.check(light ~= nil, "Bohlam harus punya PointLight.")
if light then
	H.check(light.Enabled == true, "PointLight harus menyala (Enabled = true).")
	H.check(light.Brightness >= 8, "Brightness PointLight harus 8.")
end
H.check(bohlam.Material == Enum.Material.Neon, "Material Bohlam harus Neon.")
LUA,
            6 => <<<'LUA'
H.boot()
local daun = H.need(H.house(), "Daun")
for kali = 1, 5 do
	H.trigger(daun)
	H.advance(0.1)
	H.check(string.lower(daun.BrickColor.Name) ~= "royal blue", "Aktivasi ke-" .. kali .. ": warna Daun belum boleh berubah menjadi Royal blue.")
end
H.trigger(daun)
H.advance(0.1)
H.check(string.lower(daun.BrickColor.Name) == "royal blue", "Tepat pada aktivasi ke-6, warna Daun harus menjadi Royal blue.")
LUA,
            7 => <<<'LUA'
H.boot()
local house = H.house()
local tombol, lampu, laser = H.need(house, "Tombol"), H.need(house, "Lampu"), H.need(house, "Laser")
H.trigger(tombol)
H.advance(0.1)
H.check(lampu.Color.G > lampu.Color.R and lampu.Color.G > lampu.Color.B, "Setelah tombol ditekan, Lampu indikator harus berwarna hijau.")
H.check(not H.alive(laser) or (laser.Transparency >= 1 and not laser.CanCollide), "Setelah tombol ditekan, pagar Laser harus menghilang.")
LUA,
            8 => <<<'LUA'
H.boot()
local house = H.house()
local saklar, lampu = H.need(house, "Saklar"), H.need(house, "Lampu")
local prompt = H.need(saklar, "ProximityPrompt")
local light = H.need(lampu, "PointLight")
H.check(prompt.ActionText == "ON", "Saat tombol masih OFF, ActionText harus menampilkan \"ON\".")
H.trigger(saklar)
H.advance(0.1)
H.check(light.Enabled == true, "Setelah ditekan, tombol menjadi ON dan Lampu harus menyala.")
H.check(prompt.ActionText == "OFF", "Saat tombol dalam kondisi ON, ActionText harus menampilkan \"OFF\".")
H.trigger(saklar)
H.advance(0.1)
H.check(light.Enabled == false, "Setelah ditekan lagi, tombol menjadi OFF dan Lampu harus mati.")
H.check(prompt.ActionText == "ON", "Saat tombol dalam kondisi OFF, ActionText harus menampilkan \"ON\".")
H.trigger(saklar)
H.advance(0.1)
H.check(prompt.ActionText == "OFF", "Setelah ditekan ketiga kali, ActionText harus kembali menampilkan \"OFF\".")
LUA,
            9 => <<<'LUA'
H.boot()
local brick = H.need(H.house(), "KillBrick")
local character = H.character()
local humanoid = character:FindFirstChildOfClass("Humanoid")
local foot = character.LeftFoot
local function dekat(a, b)
	return math.abs(a - b) < 0.5
end
H.touch(brick, foot)
H.advance(1.5)
H.check(humanoid.Health > 0, "Karakter tidak boleh langsung mati saat menyentuh Kill Brick.")
H.check(dekat(humanoid.Health, 50), "Sekali sentuh: Health harus berkurang 50 HP (100 menjadi 50), sekarang " .. humanoid.Health .. ".")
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
     * Papan soal (dengan pita judul) dan tiang penyangganya.
     *
     * @param  array<string, mixed>  $meta
     * @param  array{0: int, 1: int, 2: int}  $color
     * @return list<array<string, mixed>>
     */
    private function signs(int $id, array $meta, RobloxPlot $plot, array $color, bool $practiceSet = false): array
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_NOQUOTES);
        $number = $practiceSet ? sprintf('LATIHAN %d', $id + 1) : ($id === -1 ? 'LATIHAN' : sprintf('MISI %02d', $id + 1));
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

        $banner = $practiceSet || $id === -1 ? 'LATIHAN  -  PRACTICE' : mb_strtoupper((string) $meta['titleEn']);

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
    private function practiceColour(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Latihan 1: saat Tombol disentuh, Balok berubah warna.
local tombol = script.Parent
local balok = tombol.Parent.Balok

tombol.Touched:Connect(function(hit)
	balok.BrickColor = BrickColor.new("@@1@@")
end)
LUA, $fixed, [['Rd', 'Really red']]);

        return [
            RobloxNodes::part('Tombol', $plot->pos(0, 0.8, 4), [5.0, 1.2, 5.0], [90, 200, 120], 'SmoothPlastic', [], [
                RobloxNodes::script('SkripTombol', $source),
            ]),
            RobloxNodes::part('Balok', $plot->pos(0, 3.0, 10), [5.0, 5.0, 5.0], [240, 240, 240], 'SmoothPlastic'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function practicePlatform(RobloxPlot $plot, bool $fixed): array
    {
        return [
            RobloxNodes::part('Platform', $plot->pos(0, 3.0, 6), [10.0, 1.0, 6.0], [90, 140, 230], 'SmoothPlastic', ['Anchored' => $fixed]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function practiceLamp(RobloxPlot $plot, bool $fixed): array
    {
        return [
            RobloxNodes::decor('Tiang', $plot->pos(0, 5.1, 6), [1.0, 10.0, 1.0], [80, 80, 90], 'Metal'),
            RobloxNodes::part('Bohlam', $plot->pos(0, 11.6, 6), [3.0, 3.0, 3.0], [255, 235, 140], $fixed ? 'Neon' : 'Plastic'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chest(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 1: klik Peti untuk mengambilnya. Jumlah Peti di leaderstats harus bertambah 1.
local peti = script.Parent
local detektor = peti.ClickDetector

detektor.MouseClick:Connect(function(player)
	local jumlahPeti = player.leaderstats.Peti
	jumlahPeti.Value = jumlahPeti.Value @@1@@ 1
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
     * Platform Obby: enam part berjajar naik seperti tangga lompat.
     *
     * @param  list<int>  $unanchored  nomor platform (0..5) yang tidak Anchored
     * @param  list<int>  $ghost  nomor platform (0..5) yang tidak CanCollide
     * @return list<array<string, mixed>>
     */
    private function obby(RobloxPlot $plot, array $unanchored, array $ghost): array
    {
        $planks = [];
        foreach ([-15, -9, -3, 3, 9, 15] as $index => $dx) {
            $planks[] = RobloxNodes::part('Platform'.($index + 1), $plot->pos($dx, 1.5 + $index * 0.6, 6), [5.0, 1.0, 5.0], [90 + $index * 22, 140, 230 - $index * 20], 'SmoothPlastic', [
                'Anchored' => ! in_array($index, $unanchored, true),
                'CanCollide' => ! in_array($index, $ghost, true),
            ]);
        }

        return [
            RobloxNodes::decor('Jurang', $plot->pos(0, 0.3, 6), [38.0, 0.2, 9.0], [190, 70, 60], 'Neon', ['CanCollide' => false, 'Transparency' => 0.35]),
            RobloxNodes::node('Model', 'Obby', [], $planks),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fallingObby(RobloxPlot $plot, bool $fixed): array
    {
        return $this->obby($plot, $fixed ? [] : [1, 3, 4], []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function solidObby(RobloxPlot $plot, bool $fixed): array
    {
        return $this->obby($plot, [], $fixed ? [] : [2, 4]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tree(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 4: saat prompt diaktifkan, batang pohon bertambah tinggi dan daun ikut naik.
local batang = script.Parent
local daun = batang.Parent.Daun
local prompt = batang.ProximityPrompt

prompt.Triggered:Connect(function(player)
	batang.Size = batang.Size + Vector3.new(0, 2, 0)
	batang.Position = batang.Position + Vector3.new(0, 1, 0)
	daun.Position = daun.Position + Vector3.new(0, 2, 0)
end)
LUA, $fixed, []);

        return [
            RobloxNodes::part('Batang', $plot->pos(0, 3.2, 8), [2.0, 6.0, 2.0], [110, 75, 45], 'Wood', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['Enabled' => $fixed, 'ActionText' => 'Tumbuhkan', 'ObjectText' => 'Pohon', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripBatang', $source),
            ]),
            RobloxNodes::part('Daun', $plot->pos(0, 8.3, 8), [8.0, 4.0, 8.0], [70, 160, 70], 'Grass'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function material(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 5: ubah warna menjadi Lime green dan Material menjadi Neon lewat Script.
local balok = script.Parent

balok.BrickColor = @@1@@
balok.@@2@@ = Enum.Material.Neon
LUA, $fixed, [['"Lime green"', 'BrickColor.new("Lime green")'], ['Matrial', 'Material']]);

        return [
            RobloxNodes::part('Balok', $plot->pos(0, 2.5, 6), [6.0, 5.0, 6.0], [163, 162, 165], 'SmoothPlastic', [], [
                RobloxNodes::script('SkripBalok', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lamp(RobloxPlot $plot, bool $fixed): array
    {
        $light = RobloxNodes::node('PointLight', 'PointLight', [
            'Enabled' => true,
            'Range' => 16.0,
            'Brightness' => $fixed ? 8.0 : 0.0,
            'Color' => [1.0, 0.9, 0.5],
        ]);

        return [
            RobloxNodes::decor('Tiang', $plot->pos(0, 5.1, 6), [1.0, 10.0, 1.0], [80, 80, 90], 'Metal'),
            RobloxNodes::part('Bohlam', $plot->pos(0, 11.6, 6), [3.0, 3.0, 3.0], [255, 235, 140], $fixed ? 'Neon' : 'Plastic', [], [$light]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaf(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 7: pada aktivasi prompt ke-6, warna daun berubah menjadi Royal blue.
local daun = script.Parent
local prompt = daun.ProximityPrompt

local jumlahAktivasi = 0

prompt.Triggered:Connect(function(player)
	jumlahAktivasi = jumlahAktivasi + 1
	if jumlahAktivasi == @@1@@ then
		daun.BrickColor = BrickColor.new("@@2@@")
	end
end)
LUA, $fixed, [['5', '6'], ['Royal Blu', 'Royal blue']]);

        return [
            RobloxNodes::decor('Batang', $plot->pos(0, 4.2, 6), [2.0, 8.0, 2.0], [110, 75, 45], 'Wood'),
            RobloxNodes::part('Daun', $plot->pos(0, 10.7, 6), [7.0, 5.0, 7.0], [70, 160, 70], 'Grass', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Sentuh', 'ObjectText' => 'Daun', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripDaun', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function security(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 8: tombol keamanan menyalakan lampu hijau dan menghilangkan pagar laser.
local tombol = script.Parent
local prompt = tombol.ProximityPrompt
local lampu = tombol.Parent.Lampu
local laser = tombol.Parent.Laser

prompt.@@1@@:Connect(function(player)
	lampu.BrickColor = BrickColor.new("Bright green")
	laser:Destroy()
end)
LUA, $fixed, [['Tried', 'Triggered']]);

        return [
            RobloxNodes::decor('TiangLaserKiri', $plot->pos(-12, 3.0, 6), [1.5, 6.0, 1.5], [70, 70, 80], 'Metal'),
            RobloxNodes::decor('TiangLaserKanan', $plot->pos(12, 3.0, 6), [1.5, 6.0, 1.5], [70, 70, 80], 'Metal'),
            RobloxNodes::part('Laser', $plot->pos(0, 3.0, 6), [22.0, 5.0, 0.4], [255, 40, 40], 'Neon', ['Transparency' => 0.3]),
            RobloxNodes::part('Lampu', $plot->pos(0, 7.5, 6), [2.0, 2.0, 2.0], [196, 40, 28], 'Neon'),
            RobloxNodes::part('Tombol', $plot->pos(-8, 1.3, 1), [2.0, 2.0, 2.0], [60, 90, 220], 'SmoothPlastic', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'Tekan', 'ObjectText' => 'Tombol keamanan', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripTombol', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function actionText(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 9: saklar ON/OFF. ActionText selalu menampilkan aksi berikutnya.
local saklar = script.Parent
local prompt = saklar.ProximityPrompt
local lampu = saklar.Parent.Lampu

local menyala = false

prompt.Triggered:Connect(function(player)
	menyala = not menyala
	lampu.PointLight.Enabled = menyala

	if menyala then
		prompt.ActionText = "@@1@@"
	else
		prompt.ActionText = "@@2@@"
	end
end)
LUA, $fixed, [['ON', 'OFF'], ['OFF', 'ON']]);

        return [
            RobloxNodes::decor('Tiang', $plot->pos(0, 4.1, 8), [1.0, 8.0, 1.0], [80, 80, 90], 'Metal'),
            RobloxNodes::part('Lampu', $plot->pos(0, 9.6, 8), [3.0, 3.0, 3.0], [255, 235, 140], 'Neon', [], [
                RobloxNodes::node('PointLight', 'PointLight', ['Enabled' => false, 'Range' => 16.0, 'Brightness' => 3.0, 'Color' => [1.0, 0.9, 0.5]]),
            ]),
            RobloxNodes::part('Saklar', $plot->pos(-8, 1.3, 3), [2.0, 2.0, 2.0], [220, 60, 60], 'SmoothPlastic', [], [
                RobloxNodes::node('ProximityPrompt', 'ProximityPrompt', ['ActionText' => 'ON', 'ObjectText' => 'Lampu', 'MaxActivationDistance' => 10.0]),
                RobloxNodes::script('SkripSaklar', $source),
            ]),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function killBrick(RobloxPlot $plot, bool $fixed): array
    {
        $source = $this->code(<<<'LUA'
-- Misi 10: Kill Brick mengurangi Health karakter sebesar 50 HP.
local brick = script.Parent
local sedangMenyentuh = false

brick.Touched:Connect(function(hit)
	local humanoid = hit.Parent:FindFirstChildOfClass("Humanoid")
	if humanoid and not sedangMenyentuh then
		sedangMenyentuh = true
		humanoid.Health = @@1@@
		wait(1)
		sedangMenyentuh = false
	end
end)
LUA, $fixed, [['0', 'humanoid.Health - 50']]);

        return [
            RobloxNodes::part('KillBrick', $plot->pos(0, 0.8, 6), [10.0, 1.2, 10.0], [220, 40, 40], 'Neon', [], [
                RobloxNodes::script('SkripKillBrick', $source),
            ]),
        ];
    }
}
