<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

/**
 * Sepuluh misi debugging Construct 3 (dari mudah ke sulit) plus satu misi latihan. Materinya mengikuti
 * delapan pekan kelas: game koin, Cars, Pinball, DigiJump, dan Cannon. Semua misi ada dalam SATU proyek
 * (satu layout per misi); ConstructMap membangunnya dan ConstructJudge menilainya dengan mesin tiruan.
 */
final class ConstructMissions
{
    /**
     * @var list<array<string, string>>
     */
    private const META = [
        [
            'title' => 'Koin untuk Digi', 'titleEn' => 'Coins for Digi', 'topic' => 'Tabrakan dan skor', 'level' => 'Mudah', 'layout' => 'Misi 01',
            'goal' => 'Digi harus bisa mengambil koin! Saat Digi menabrak Koin: koinnya hilang, Digi tetap ada, dan skor (variabel SkorKoin) bertambah 10 lalu tampil di teks. Sekarang yang hilang malah Digi.',
            'goalEn' => 'Digi must collect coins! When Digi hits a Koin: the coin disappears, Digi stays, and the score (variable SkorKoin) goes up by 10 and shows in the text. Right now Digi disappears instead.',
            'hint' => 'Layout "Misi 01" / event sheet "Misi01"',
        ],
        [
            'title' => 'Jalan dengan Panah', 'titleEn' => 'Walk with arrows', 'topic' => 'Keyboard dan posisi', 'level' => 'Mudah', 'layout' => 'Misi 02',
            'goal' => 'Tobi harus bergerak sesuai tombol panah: kanan ke kanan, kiri ke kiri, atas naik, bawah turun. Sekarang ada arah yang terbalik. (Boleh pakai event atau perilaku 8 Direction, asal Tobi mau berjalan.)',
            'goalEn' => 'Tobi must follow the arrow keys: right goes right, left goes left, up goes up, down goes down. Right now some direction is reversed. (You may use events or the 8 Direction behavior, as long as Tobi walks.)',
            'hint' => 'Layout "Misi 02" / event sheet "Misi02"',
        ],
        [
            'title' => 'Mobil Mogok', 'titleEn' => 'Broken-down car', 'topic' => 'Perilaku Car', 'level' => 'Mudah', 'layout' => 'Misi 03',
            'goal' => 'Mobil harus bisa dikendarai! Tekan panah atas: mobil maju. Tekan panah kanan sambil maju: mobil berbelok. Sekarang mobilnya diam saja. Periksa perilaku Car-nya.',
            'goalEn' => 'The car must be drivable! Press Up: it drives forward. Press Right while moving: it turns. Right now it just sits there. Check its Car behavior.',
            'hint' => 'Layout "Misi 03" / objek Mobil / perilaku Car',
        ],
        [
            'title' => 'Tembok Jalan', 'titleEn' => 'Road wall', 'topic' => 'Perilaku Solid', 'level' => 'Mudah', 'layout' => 'Misi 04',
            'goal' => 'Mobil tidak boleh menembus tembok di ujung jalan! Kendarai mobil terus maju: mobil harus berhenti di depan tembok. Sekarang mobilnya menembus tembok seperti hantu.',
            'goalEn' => 'The car must not drive through the wall at the end of the road! Keep driving: it must stop in front of the wall. Right now it passes through like a ghost.',
            'hint' => 'Layout "Misi 04" / objek TembokJalan',
        ],
        [
            'title' => 'Bola Jatuh', 'titleEn' => 'Falling ball', 'topic' => 'Nyawa dan layout', 'level' => 'Sedang', 'layout' => 'Misi 05',
            'goal' => 'Pinball: kalau bola jatuh keluar layout, nyawa (variabel Nyawa, awalnya 3) berkurang 1 dan bola kembali ke atas. Sekarang nyawanya malah bertambah.',
            'goalEn' => 'Pinball: when the ball falls out of the layout, lives (variable Nyawa, starts at 3) go down by 1 and the ball goes back to the top. Right now lives go UP.',
            'hint' => 'Layout "Misi 05" / event sheet "Misi05"',
        ],
        [
            'title' => 'Bumper Pinball', 'titleEn' => 'Pinball bumper', 'topic' => 'Tabrakan antar objek', 'level' => 'Sedang', 'layout' => 'Misi 06',
            'goal' => 'Bola yang menabrak Bumper harus memberi 100 poin (variabel SkorBumper). Menabrak dinding tidak memberi poin. Sekarang kondisinya memakai objek yang salah.',
            'goalEn' => 'A ball hitting a Bumper must give 100 points (variable SkorBumper). Hitting the wall gives nothing. Right now the condition uses the wrong object.',
            'hint' => 'Layout "Misi 06" / event sheet "Misi06"',
        ],
        [
            'title' => 'Papan Tembus Atas', 'titleEn' => 'One-way platform', 'topic' => 'Platform dan Jump-thru', 'level' => 'Sedang', 'layout' => 'Misi 07',
            'goal' => 'Digi berdiri di atas papan melayang. Papan itu harus bisa diinjak dari atas (perilaku Jump-thru) supaya Digi tidak jatuh menembusnya. Lantai di bawah tetap harus kokoh.',
            'goalEn' => 'Digi stands on a floating board. The board must be walkable from above (Jump-thru behavior) so Digi does not fall through. The ground below must stay solid.',
            'hint' => 'Layout "Misi 07" / objek Papan',
        ],
        [
            'title' => 'Kamera Ikut Digi', 'titleEn' => 'Camera follows Digi', 'topic' => 'Perilaku Scroll To', 'level' => 'Sedang', 'layout' => 'Misi 08',
            'goal' => 'Levelnya panjang. Saat Digi berlari ke kanan, layar (kamera) harus ikut bergerak mengikuti Digi. Sekarang layarnya diam dan Digi keluar dari layar.',
            'goalEn' => 'The level is long. When Digi runs right, the screen (camera) must follow. Right now the screen stays still and Digi runs off it.',
            'hint' => 'Layout "Misi 08" / objek Digi',
        ],
        [
            'title' => 'Meriam Menembak', 'titleEn' => 'Cannon fire', 'topic' => 'Mouse, sudut, spawn', 'level' => 'Sulit', 'layout' => 'Misi 09',
            'goal' => 'Meriam harus menghadap ke arah mouse. Saat layar diklik, sebuah Peluru muncul dari ujung meriam (image point 1) dan melesat ke arah mouse. Sekarang meriamnya menghadap ke arah yang salah.',
            'goalEn' => 'The cannon must face the mouse. When you click, a Peluru appears at the cannon muzzle (image point 1) and flies toward the mouse. Right now the cannon faces the wrong way.',
            'hint' => 'Layout "Misi 09" / event sheet "Misi09"',
        ],
        [
            'title' => 'Tembak Sasaran', 'titleEn' => 'Hit the target', 'topic' => 'Destroy dan membersihkan', 'level' => 'Sulit', 'layout' => 'Misi 10',
            'goal' => 'Peluru yang kena Sasaran: Sasaran dan Peluru sama-sama hilang dan SkorSasaran bertambah 1. Peluru yang meleset sampai keluar layout juga harus dihapus supaya game tidak berat.',
            'goalEn' => 'A Peluru that hits the Sasaran: both disappear and SkorSasaran goes up by 1. A Peluru that misses and leaves the layout must also be removed so the game does not slow down.',
            'hint' => 'Layout "Misi 10" / event sheet "Misi10"',
        ],
    ];

    private const PRACTICE_META = [
        'id' => -1,
        'title' => 'Latihan: koin pertama', 'titleEn' => 'Practice: first coin', 'topic' => 'Latihan', 'level' => 'Latihan', 'layout' => 'Latihan',
        'goal' => 'Latihan! Saat Digi menabrak Koin, koinnya harus hilang (bukan Digi), dan SkorKoin bertambah 10. Perbaiki event-nya lalu simpan sebagai proyek tunggal (.c3p) dan unggah.',
        'goalEn' => 'Practice! When Digi hits a Koin the coin must disappear (not Digi) and SkorKoin goes up by 10. Fix the event, save as a single-file project (.c3p) and upload.',
        'hint' => 'Layout "Latihan" / event sheet "Latihan"',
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
}
