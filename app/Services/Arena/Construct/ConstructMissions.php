<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

/**
 * Sepuluh misi debugging Construct 3 (dari mudah ke sulit) plus satu misi latihan. Materinya mengikuti
 * pekan kelas: game koin, Cars, Pinball, DigiJump, dan Cannon. Semua misi ada dalam SATU proyek
 * (satu layout per misi); ConstructMap membangunnya dan ConstructJudge menilainya dengan mesin tiruan.
 */
final class ConstructMissions
{
    /**
     * @var list<array<string, string>>
     */
    private const META = [
        [
            'title' => 'Mengumpulkan Koin', 'titleEn' => 'Collecting Coins', 'layout' => 'Misi 01',
            'goal' => 'Setiap kali Digi menyentuh koin, koin harus menghilang dan skor bertambah 10 poin.',
            'goalEn' => 'Every time Digi touches a coin, the coin must disappear and the score must increase by 10 points.',
            'hint' => 'Layout "Misi 01" / event sheet "Misi01". Variabel: SkorKoin',
        ],
        [
            'title' => 'Berdiri di Atas Platform', 'titleEn' => 'Standing on Platforms', 'layout' => 'Misi 02',
            'goal' => 'Digi harus bisa berdiri di atas platform tanpa jatuh menembusnya.',
            'goalEn' => 'Digi must be able to stand on the platforms without falling through them.',
            'hint' => 'Layout "Misi 02" / event sheet "Misi02"',
        ],
        [
            'title' => 'Animasi Karakter', 'titleEn' => 'Character Animations', 'layout' => 'Misi 03',
            'goal' => 'Animasi Tobi masih belum sesuai dengan gerakannya. Perbaiki animasi Tobi sesuai ketentuan berikut: saat berjalan → Walk; saat melompat → Jump; saat diam → Idle.',
            'goalEn' => 'Tobi\'s animations do not match his movements. Fix Tobi\'s animations using the following rules: walking → Walk; jumping → Jump; standing still → Idle.',
            'hint' => 'Layout "Misi 03" / event sheet "Misi03". Animasi: Idle, Walk, Jump',
        ],
        [
            'title' => 'Kamera Mengikuti Karakter', 'titleEn' => 'Camera Follow', 'layout' => 'Misi 04',
            'goal' => 'Kamera harus selalu mengikuti pergerakan Digi dari awal hingga akhir lintasan.',
            'goalEn' => 'The camera must follow Digi\'s movements from the beginning to the end of the level.',
            'hint' => 'Layout "Misi 04" / event sheet "Misi04"',
        ],
        [
            'title' => 'Hitung Mundur', 'titleEn' => 'Countdown Timer', 'layout' => 'Misi 05',
            'goal' => 'Timer harus dimulai dari 60 detik dan berkurang 1 setiap detik hingga berhenti di angka 0.',
            'goalEn' => 'The timer must start at 60 seconds and count down by 1 every second until it reaches 0.',
            'hint' => 'Layout "Misi 05" / event sheet "Misi05". Variabel: Waktu',
        ],
        [
            'title' => 'Platform Jatuh', 'titleEn' => 'Falling Platforms', 'layout' => 'Misi 06',
            'goal' => 'Setiap platform yang terkena tembakan meriam harus jatuh. Periksa dan pastikan semua platform berfungsi dengan benar.',
            'goalEn' => 'Every platform hit by a cannonball must fall. Check and make sure all platforms work correctly.',
            'hint' => 'Layout "Misi 06" / event sheet "Misi06". Variabel objek: Jatuh',
        ],
        [
            'title' => 'Nyawa Karakter', 'titleEn' => 'Character Lives', 'layout' => 'Misi 07',
            'goal' => 'Setiap kali Digi terkena peluru, nyawa Digi harus berkurang 1.',
            'goalEn' => 'Every time Digi is hit by a bullet, Digi must lose 1 life.',
            'hint' => 'Layout "Misi 07" / event sheet "Misi07". Variabel: Nyawa',
        ],
        [
            'title' => 'Menghindari Tembok', 'titleEn' => 'Stopping at the Wall', 'layout' => 'Misi 08',
            'goal' => 'Mobil harus berhenti di depan tembok dan tidak boleh menembusnya, meskipun tombol panah atas (↑) terus ditekan.',
            'goalEn' => 'The car must stop in front of the wall and must not pass through it, even when the up arrow key (↑) is held down.',
            'hint' => 'Layout "Misi 08" / event sheet "Misi08"',
        ],
        [
            'title' => 'Alur Permainan', 'titleEn' => 'Game Flow', 'layout' => 'Misi 09',
            'goal' => 'Perbaiki alur permainan sesuai ketentuan berikut: (1) saat tombol START diklik, permainan dimulai; (2) saat skor mencapai 5, tampilkan layar MENANG; (3) saat tombol ULANGI diklik di layar MENANG, kembali ke layar start / awal; (4) jika permainan berakhir sebelum skor mencapai 5, tampilkan layar KALAH; (5) saat tombol ULANGI diklik di layar KALAH, langsung mulai permainan kembali.',
            'goalEn' => 'Fix the game flow using the following rules: (1) when the START button is clicked, the game begins; (2) when the score reaches 5, show the WIN screen; (3) when the RETRY button is clicked on the WIN screen, return to the start screen; (4) if the game ends before the score reaches 5, show the LOSE screen; (5) when the RETRY button is clicked on the LOSE screen, restart the game immediately.',
            'hint' => 'Layout "Misi 09" (start), "Misi 09 Game", "Misi 09 Menang", "Misi 09 Kalah". Variabel: SkorGame, WaktuGame',
        ],
        [
            'title' => 'Menembakkan Meriam', 'titleEn' => 'Firing the Cannon', 'layout' => 'Misi 10',
            'goal' => 'Meriam harus selalu mengarah ke kursor. Setiap kali layar diklik, satu peluru harus meluncur dari ujung meriam ke arah kursor.',
            'goalEn' => 'The cannon must always point toward the cursor. Every time the screen is clicked, one cannonball must be fired from the tip of the cannon toward the cursor.',
            'hint' => 'Layout "Misi 10" / event sheet "Misi10"',
        ],
    ];

    private const PRACTICE_META = [
        'id' => -1,
        'title' => 'Latihan: koin pertama', 'titleEn' => 'Practice: first coin', 'layout' => 'Latihan',
        'goal' => 'Latihan! Saat Digi menabrak Koin, koinnya harus hilang (bukan Digi), dan SkorKoin bertambah 10. Perbaiki event-nya lalu simpan sebagai proyek tunggal (.c3p) dan unggah.',
        'goalEn' => 'Practice! When Digi hits a Koin the coin must disappear (not Digi) and SkorKoin goes up by 10. Fix the event, save as a single-file project (.c3p) and upload.',
        'hint' => 'Layout "Latihan" / event sheet "Latihan"',
    ];

    /**
     * Tiga soal latihan Construct yang sangat sederhana (sesi latihan, bukan lomba).
     *
     * @var list<array<string, string>>
     */
    private const PRACTICE_SET = [
        [
            'title' => 'Tombol Start', 'titleEn' => 'Start Button', 'layout' => 'Latihan 1',
            'goal' => 'Saat tombol START diklik, permainan harus pindah ke layout "Latihan 1 Game".',
            'goalEn' => 'When the START button is clicked, the game must go to the layout "Latihan 1 Game".',
            'hint' => 'Layout "Latihan 1" / event sheet "Latihan1"',
        ],
        [
            'title' => 'Berdiri di Platform', 'titleEn' => 'Standing on the Platform', 'layout' => 'Latihan 2',
            'goal' => 'Digi harus bisa berdiri di atas platform tanpa jatuh menembusnya.',
            'goalEn' => 'Digi must be able to stand on the platform without falling through it.',
            'hint' => 'Layout "Latihan 2" / objek Platform2 (lihat Behaviors)',
        ],
        [
            'title' => 'Musuh Mengenai Pemain', 'titleEn' => 'Enemy Hits the Player', 'layout' => 'Latihan 3',
            'goal' => 'Musuh berjalan terus ke kiri dan ke kanan. Setiap kali musuh mengenai Digi, Nyawa harus berkurang 1.',
            'goalEn' => 'The enemy keeps walking left and right. Every time the enemy touches Digi, Nyawa (lives) must go down by 1.',
            'hint' => 'Layout "Latihan 3" / event sheet "Latihan3". Variabel: Nyawa',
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
