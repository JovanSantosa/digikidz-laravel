<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct;

use App\Services\Arena\Construct\Sim\Engine;
use App\Services\Arena\Construct\Sim\Instance;
use App\Services\Arena\Construct\Sim\SimulationException;

/**
 * Menilai proyek Construct dari PERILAKU-nya: setiap misi dijalankan di mesin tiruan (event sheet, perilaku,
 * tabrakan, keyboard, dan mouse), lalu hasilnya dicek. Cara peserta memperbaiki bebas, asal hasilnya benar.
 */
final class ConstructJudge
{
    private const LEFT = 37;

    private const UP = 38;

    private const RIGHT = 39;

    private const DOWN = 40;

    public function __construct(private readonly ConstructMissions $missions) {}

    /**
     * @param  array<string, mixed>  $project  hasil ConstructProject::read()
     * @return list<array{ok: bool, note?: string}>
     */
    public function judgeAll(array $project): array
    {
        $results = [];
        foreach ($this->missions->all() as $mission) {
            $results[] = $this->run($project, (string) $mission['layout'], match ($mission['id']) {
                0 => fn (Engine $e): ?string => $this->coins($e),
                1 => $this->platforms(...),
                2 => $this->animation(...),
                3 => $this->camera(...),
                4 => $this->countdown(...),
                5 => $this->fallingPlatforms(...),
                6 => $this->lives(...),
                7 => $this->wall(...),
                8 => $this->flow(...),
                default => $this->cannon(...),
            });
        }

        return $results;
    }

    /**
     * Menilai tiga soal latihan sederhana (tombol start, platform solid, musuh dan nyawa).
     *
     * @param  array<string, mixed>  $project
     * @return list<array{ok: bool, note?: string}>
     */
    public function judgePracticeSet(array $project): array
    {
        return [
            $this->run($project, 'Latihan 1', $this->practiceStart(...)),
            $this->run($project, 'Latihan 2', $this->practicePlatform(...)),
            $this->run($project, 'Latihan 3', $this->practiceEnemy(...)),
        ];
    }

    /**
     * @param  array<string, mixed>  $project
     * @return array{ok: bool, note?: string}
     */
    public function judgePractice(array $project): array
    {
        return $this->run($project, 'Latihan', fn (Engine $e): ?string => $this->coins($e));
    }

    /**
     * @param  array<string, mixed>  $project
     * @param  callable(Engine): ?string  $scenario
     * @return array{ok: bool, note?: string}
     */
    private function run(array $project, string $layout, callable $scenario): array
    {
        if (! isset($project['layouts'][$layout])) {
            return ['ok' => false, 'note' => 'Layout "'.$layout.'" tidak ditemukan. Jangan mengubah nama atau menghapus layout misi.'];
        }

        $engine = new Engine($project);
        try {
            $engine->startLayout($layout);
            $problem = $scenario($engine);
        } catch (SimulationException $e) {
            $problem = $e->getMessage();
        }

        if ($problem === null) {
            return ['ok' => true];
        }
        $note = $problem;
        if ($engine->unsupported !== []) {
            $note .= ' (Penilai belum mengenali: '.implode(', ', array_slice(array_keys($engine->unsupported), 0, 3)).'.)';
        }

        return ['ok' => false, 'note' => $note];
    }

    // --- Skenario ---------------------------------------------------------------------------------

    private function coins(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi1');
        $coins = $e->alive('Koin1');
        if ($coins === []) {
            throw new SimulationException('Objek Koin1 tidak ada di layout ini.');
        }
        $this->variable($e, 'SkorKoin');

        $first = $coins[0];
        $digi->x = $first->x;
        $digi->y = $first->y;
        $e->seconds(0.2);

        if ($e->first('Digi1') === null) {
            return 'Digi ikut hilang saat menabrak koin. Yang harus dihapus adalah koinnya.';
        }
        if ($e->count('Koin1') !== count($coins) - 1) {
            return 'Koin yang ditabrak Digi harus hilang (tepat satu koin).';
        }
        if ($this->number($e->vars['SkorKoin']) !== 10.0) {
            return 'Setelah satu koin, SkorKoin harus 10 (sekarang '.$this->show($e->vars['SkorKoin']).').';
        }
        $label = $e->first('Skor1');
        if ($label !== null && ! str_contains($label->text, '10')) {
            return 'Teks Skor1 harus ikut berubah menampilkan skor 10 (sekarang "'.$label->text.'").';
        }

        $second = $e->alive('Koin1')[0] ?? null;
        if ($second !== null) {
            $digi->x = $second->x;
            $digi->y = $second->y;
            $e->seconds(0.2);
            if ($this->number($e->vars['SkorKoin']) !== 20.0) {
                return 'Koin kedua juga harus menambah skor 10 (SkorKoin harus 20, sekarang '.$this->show($e->vars['SkorKoin']).').';
            }
        }

        return null;
    }

    private function wall(Engine $e): ?string
    {
        $car = $this->need($e, 'Mobil8');
        $wall = $this->need($e, 'TembokJalan');
        $e->press(self::UP);
        $e->seconds(6);
        $e->release(self::UP);
        if ($car->x < $wall->x - 300) {
            return 'Mobil tidak bisa dikendarai maju. Pastikan perilaku Car mobil masih menyala.';
        }
        $left = $wall->bounds()[0];
        if ($car->bounds()[2] > $left + 1) {
            return 'Mobil menembus tembok! Tembok harus bersifat Solid supaya mobil berhenti di depannya.';
        }

        return null;
    }

    private function platforms(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi2');
        $boards = $e->alive('Papan2');
        if ($boards === []) {
            throw new SimulationException('Objek Papan2 tidak ditemukan di layout ini. Jangan menghapus atau mengganti nama objek misi.');
        }

        foreach ($boards as $index => $board) {
            $digi->x = $board->x;
            $digi->y = $board->y - 70;
            foreach ($digi->behaviors as $name => $behavior) {
                $digi->behaviors[$name]['state'] = [];
            }
            $e->seconds(1.5);
            if ($digi->y > $board->y - 30) {
                return 'Digi jatuh menembus platform ke-'.($index + 1).'. Setiap platform harus bisa diinjak dari atas.';
            }
        }

        $digi->x = 880;
        $digi->y = 300;
        foreach ($digi->behaviors as $name => $behavior) {
            $digi->behaviors[$name]['state'] = [];
        }
        $e->seconds(1.5);
        if ($digi->y < 460 || $digi->y > 482) {
            return 'Lantai harus tetap kokoh: Digi harus berdiri di atas Lantai, tidak menembusnya.';
        }

        return null;
    }

    private function animation(Engine $e): ?string
    {
        $tobi = $this->need($e, 'Tobi3');
        $e->seconds(1);
        if ($tobi->animation !== 'Idle') {
            return 'Saat Tobi diam, animasinya harus Idle (sekarang "'.$tobi->animation.'").';
        }

        $e->press(self::RIGHT);
        $e->seconds(0.5);
        if ($tobi->animation !== 'Walk') {
            return 'Saat Tobi berjalan, animasinya harus Walk (sekarang "'.$tobi->animation.'").';
        }
        $e->release(self::RIGHT);
        $e->seconds(1.5);
        if ($tobi->animation !== 'Idle') {
            return 'Setelah Tobi berhenti, animasinya harus kembali Idle (sekarang "'.$tobi->animation.'").';
        }

        $e->press(self::UP);
        $e->seconds(0.2);
        $e->release(self::UP);
        $e->seconds(0.1);
        if ($tobi->animation !== 'Jump') {
            return 'Saat Tobi melompat, animasinya harus Jump (sekarang "'.$tobi->animation.'").';
        }
        $e->seconds(2);
        if ($tobi->animation !== 'Idle') {
            return 'Setelah mendarat, animasi Tobi harus kembali Idle (sekarang "'.$tobi->animation.'").';
        }

        return null;
    }

    private function countdown(Engine $e): ?string
    {
        $this->variable($e, 'Waktu');
        $e->tick();
        if ($this->number($e->vars['Waktu']) !== 60.0) {
            return 'Timer harus dimulai dari 60 (sekarang '.$this->show($e->vars['Waktu']).').';
        }

        $e->seconds(10.5);
        if ($this->number($e->vars['Waktu']) !== 50.0) {
            return 'Timer harus berkurang 1 setiap detik: setelah 10 detik harus 50 (sekarang '.$this->show($e->vars['Waktu']).').';
        }

        $e->seconds(65);
        $now = $this->number($e->vars['Waktu']);
        if ($now < 0) {
            return 'Timer tidak boleh menjadi minus (sekarang '.$this->show($now).'). Berhentikan di angka 0.';
        }
        if ($now !== 0.0) {
            return 'Setelah 75 detik timer harus berhenti di 0 (sekarang '.$this->show($now).').';
        }

        return null;
    }

    private function fallingPlatforms(Engine $e): ?string
    {
        $boards = $e->alive('Papan6');
        if ($boards === []) {
            throw new SimulationException('Objek Papan6 tidak ditemukan di layout ini. Jangan menghapus atau mengganti nama objek misi.');
        }
        $this->need($e, 'Meriam6');

        $fallen = [];
        foreach ($boards as $index => $board) {
            $before = [];
            foreach ($boards as $other) {
                $before[$other->uid] = $other->y;
            }
            $e->create('Peluru6', 'Main', $board->x, $board->y);
            $e->seconds(0.5);

            if ($board->y - $before[$board->uid] < 40) {
                return 'Platform ke-'.($index + 1).' (X '.round($board->x).') terkena peluru tetapi tidak jatuh. Periksa objek dan propertinya.';
            }
            foreach ($boards as $other) {
                if ($other !== $board && ! in_array($other->uid, $fallen, true) && abs($other->y - $before[$other->uid]) > 1) {
                    return 'Hanya platform yang terkena peluru yang boleh jatuh.';
                }
            }
            $fallen[] = $board->uid;
            $board->collisions = false;
        }

        return null;
    }

    private function lives(Engine $e): ?string
    {
        $cannon = $this->need($e, 'Meriam7');
        $digi = $this->need($e, 'Digi7');
        $lives = $this->variable($e, 'Nyawa');

        $problem = $this->aimAndFire($e, $cannon, 'Peluru7', $digi->x, $digi->y, true);
        if ($problem !== null) {
            return $problem;
        }
        $e->seconds(0.2);
        if ($this->number($e->vars['Nyawa']) !== $lives) {
            return 'Nyawa tidak boleh berkurang sebelum peluru mengenai Digi.';
        }
        $e->seconds(1.5);
        $now = $this->number($e->vars['Nyawa']);
        if ($now !== $lives - 1) {
            return 'Setiap peluru mengenai Digi, Nyawa harus berkurang tepat 1 (sekarang '.$this->show($now).', seharusnya '.$this->show($lives - 1).').';
        }

        $e->moveMouse(700, 100);
        $e->tick();
        $e->click(700, 100);
        $e->seconds(3);
        if ($this->number($e->vars['Nyawa']) !== $lives - 1) {
            return 'Peluru yang tidak mengenai Digi tidak boleh mengurangi Nyawa.';
        }

        for ($shot = 2; $shot <= $lives; $shot++) {
            $problem = $this->aimAndFire($e, $cannon, 'Peluru7', 700, 400, true);
            if ($problem !== null) {
                return $problem;
            }
            $e->seconds(1.5);
        }
        if ($this->number($e->vars['Nyawa']) !== 0.0) {
            return 'Setelah '.$this->show($lives).' peluru mengenai Digi, Nyawa harus 0 (sekarang '.$this->show($e->vars['Nyawa']).').';
        }
        if ($e->first('Digi7') !== null) {
            return 'Saat Nyawa sudah 0, Digi harus tetap dihapus (event bawaan jangan dihapus).';
        }

        $e->moveMouse(700, 400);
        $e->tick();
        $e->click(700, 400);
        $e->seconds(1.5);
        if ($this->number($e->vars['Nyawa']) < 0) {
            return 'Nyawa tidak boleh menjadi negatif (sekarang '.$this->show($e->vars['Nyawa']).').';
        }

        return null;
    }

    private function flow(Engine $e): ?string
    {
        $press = function (string $type) use ($e): void {
            $button = $this->need($e, $type);
            $e->click($button->x, $button->y);
            $e->tick();
        };

        $press('TombolStart');
        if ($e->layoutName !== 'Misi 09 Game') {
            return 'Saat tombol START diklik, permainan harus dimulai (pindah ke layout "Misi 09 Game").';
        }

        $digi = $this->need($e, 'Digi9');
        for ($n = 0; $n < 5; $n++) {
            $coin = $e->alive('Koin9')[0] ?? null;
            if ($coin === null) {
                break;
            }
            $digi->x = $coin->x;
            $digi->y = $coin->y;
            $e->seconds(0.2);
        }
        $e->seconds(0.3);
        if ($e->layoutName !== 'Misi 09 Menang') {
            return 'Saat skor mencapai 5, layar MENANG harus tampil (skor sekarang '.$this->show($e->vars['SkorGame'] ?? 0).').';
        }

        $press('TombolUlangi');
        if ($e->layoutName !== 'Misi 09') {
            return 'Saat tombol ULANGI diklik di layar MENANG, permainan harus kembali ke layar start ("Misi 09").';
        }

        $press('TombolStart');
        if ($e->layoutName !== 'Misi 09 Game') {
            return 'Setelah kembali ke layar start, tombol START harus bisa memulai permainan lagi.';
        }
        $e->seconds(16);
        if ($e->layoutName !== 'Misi 09 Kalah') {
            return 'Jika permainan berakhir sebelum skor mencapai 5, layar KALAH harus tampil.';
        }

        $press('TombolUlangi');
        if ($e->layoutName !== 'Misi 09 Game') {
            return 'Saat tombol ULANGI diklik di layar KALAH, permainan harus langsung dimulai kembali (layout "Misi 09 Game").';
        }
        if ($this->number($e->vars['SkorGame'] ?? 0) !== 0.0) {
            return 'Saat permainan dimulai ulang, Skor harus kembali 0.';
        }

        return null;
    }

    private function practiceStart(Engine $e): ?string
    {
        $button = $this->need($e, 'TombolStart');
        $e->click($button->x, $button->y);
        $e->tick();
        if ($e->layoutName !== 'Latihan 1 Game') {
            return 'Saat tombol START diklik, permainan harus pindah ke layout "Latihan 1 Game".';
        }

        return null;
    }

    private function practicePlatform(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi');
        $board = $this->need($e, 'Papan');
        $e->seconds(2);
        if ($digi->y > $board->y - 30) {
            return 'Digi jatuh menembus Papan. Papan harus kokoh supaya Digi bisa berdiri di atasnya.';
        }

        return null;
    }

    private function practiceEnemy(Engine $e): ?string
    {
        $enemy = $this->need($e, 'Musuh');
        $this->need($e, 'Pemain');
        $lives = $this->variable($e, 'Nyawa');

        $left = $right = $enemy->x;
        $after = $lives;
        for ($step = 0; $step < 240; $step++) {
            $e->seconds(0.05);
            $left = min($left, $enemy->x);
            $right = max($right, $enemy->x);
            $now = $this->number($e->vars['Nyawa']);
            if ($after === $lives && $now !== $lives) {
                $after = $now;
                if ($now !== $lives - 1) {
                    return 'Saat musuh mengenai Digi, Nyawa harus berkurang 1 (sekarang '.$this->show($now).', seharusnya '.$this->show($lives - 1).').';
                }
                break;
            }
        }
        if ($after === $lives) {
            return 'Saat musuh berjalan melewati Digi, Nyawa harus berkurang 1.';
        }
        if ($right - $left < 300) {
            return 'Musuh harus berjalan terus ke kiri dan ke kanan tanpa berhenti.';
        }

        return null;
    }

    private function camera(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi4');
        $e->press(self::RIGHT);
        $e->seconds(3);
        $e->release(self::RIGHT);
        if ($digi->x < 600) {
            return 'Digi tidak bisa berlari ke kanan. Periksa perilaku Platform pada Digi8.';
        }
        if (abs($e->scrollX - $digi->x) > 60) {
            return 'Kamera harus mengikuti Digi (perilaku Scroll To). Digi ada di X '.round($digi->x).', layar masih di X '.round($e->scrollX).'.';
        }

        return null;
    }

    private function cannon(Engine $e): ?string
    {
        $cannon = $this->need($e, 'Meriam10');
        $base = $e->count('Peluru10');
        $problem = $this->aimAndFire($e, $cannon, 'Peluru10', 520, 120);
        if ($problem !== null) {
            return $problem;
        }
        if ($e->count('Peluru10') !== $base + 1) {
            return 'Satu klik harus memunculkan tepat satu Peluru.';
        }

        return null;
    }

    // --- Pembantu ----------------------------------------------------------------------------------

    private function aimAndFire(Engine $e, Instance $cannon, string $bulletType, float $mx, float $my, bool $aimsOnClick = false): ?string
    {
        $e->moveMouse($mx, $my);
        $e->tick();
        $want = rad2deg(atan2($my - $cannon->y, $mx - $cannon->x));
        $diff = fmod(abs($cannon->degrees() - $want), 360);
        if (! $aimsOnClick && min($diff, 360 - $diff) > 6) {
            return 'Meriam harus menghadap ke mouse (sudut seharusnya '.round($want).'°, sekarang '.round($cannon->degrees()).'°).';
        }

        $before = $e->count($bulletType);
        $e->click($mx, $my);
        $bullets = $e->alive($bulletType);
        if (count($bullets) <= $before) {
            return 'Klik harus memunculkan Peluru dari ujung meriam (Spawn another object, image point 1).';
        }
        $bullet = $bullets[count($bullets) - 1];
        [$px, $py] = $cannon->toWorld(0.97, 0.5);
        if (hypot($bullet->x - $px, $bullet->y - $py) > 25) {
            return 'Peluru harus muncul di ujung meriam (image point 1), bukan di tempat lain.';
        }
        $startX = $bullet->x;
        $startY = $bullet->y;
        $e->seconds(0.2);
        if (hypot($bullet->x - $startX, $bullet->y - $startY) < 20) {
            return 'Peluru harus melesat (perilaku Bullet menyala).';
        }
        $flight = rad2deg(atan2($bullet->y - $startY, $bullet->x - $startX));
        $gap = fmod(abs($flight - $want), 360);
        if (min($gap, 360 - $gap) > 8) {
            return 'Peluru harus melesat ke arah mouse.';
        }

        return null;
    }

    private function need(Engine $e, string $type): Instance
    {
        $instance = $e->first($type);
        if ($instance === null) {
            throw new SimulationException('Objek '.$type.' tidak ditemukan di layout ini. Jangan menghapus atau mengganti nama objek misi.');
        }

        return $instance;
    }

    private function variable(Engine $e, string $name): float
    {
        if (! array_key_exists($name, $e->vars)) {
            throw new SimulationException('Variabel global '.$name.' tidak ditemukan. Jangan menghapus atau mengganti namanya.');
        }

        return $this->number($e->vars[$name]);
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function show(mixed $value): string
    {
        return is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value;
    }
}
