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
                1 => $this->walk(...),
                2 => $this->car(...),
                3 => $this->wall(...),
                4 => $this->ball(...),
                5 => $this->bumper(...),
                6 => $this->board(...),
                7 => $this->camera(...),
                8 => $this->cannon(...),
                default => $this->target(...),
            });
        }

        return $results;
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

    private function walk(Engine $e): ?string
    {
        $tobi = $this->need($e, 'Tobi2');
        $moves = [
            ['kanan', self::RIGHT, 1, 0],
            ['kiri', self::LEFT, -1, 0],
            ['atas', self::UP, 0, -1],
            ['bawah', self::DOWN, 0, 1],
        ];
        foreach ($moves as [$name, $key, $dx, $dy]) {
            $x = $tobi->x;
            $y = $tobi->y;
            $e->press($key);
            $e->seconds(0.4);
            $e->release($key);
            $e->seconds(0.6);
            $along = ($tobi->x - $x) * $dx + ($tobi->y - $y) * $dy;
            $across = abs(($tobi->x - $x) * $dy) + abs(($tobi->y - $y) * $dx);
            if ($along < 20) {
                $other = $along < -20 ? ' Tobi malah bergerak ke arah sebaliknya.' : ' Tobi tidak bergerak.';

                return 'Saat panah '.$name.' ditekan, Tobi harus bergerak ke '.$name.'.'.$other;
            }
            if ($across > 8) {
                return 'Panah '.$name.' membuat Tobi bergeser ke samping juga. Periksa event-nya.';
            }
        }

        return null;
    }

    private function car(Engine $e): ?string
    {
        $car = $this->need($e, 'Mobil3');
        $x = $car->x;
        $e->press(self::UP);
        $e->seconds(1.5);
        if ($car->x - $x < 60) {
            return 'Mobil tidak maju saat panah atas ditekan. Periksa perilaku Car (properti Default controls).';
        }
        $angle = $car->degrees();
        $e->press(self::RIGHT);
        $e->seconds(0.8);
        $e->release(self::RIGHT);
        $e->release(self::UP);
        if ($car->degrees() - $angle < 10) {
            return 'Mobil tidak berbelok ke kanan saat panah kanan ditekan sambil maju.';
        }

        return null;
    }

    private function wall(Engine $e): ?string
    {
        $car = $this->need($e, 'Mobil4');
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

    private function ball(Engine $e): ?string
    {
        $ball = $this->need($e, 'Bola5');
        $lives = $this->variable($e, 'Nyawa');
        for ($i = 0; $i < 720 && $this->number($e->vars['Nyawa']) === $lives; $i++) {
            $e->tick();
        }
        $now = $this->number($e->vars['Nyawa']);
        if ($now === $lives) {
            return 'Bola jatuh keluar layout tetapi Nyawa tidak berubah.';
        }
        if ($now > $lives) {
            return 'Nyawa malah bertambah saat bola jatuh (jadi '.$this->show($now).'). Nyawa harus berkurang 1.';
        }
        if ($now !== $lives - 1) {
            return 'Nyawa harus berkurang tepat 1 setiap bola jatuh (sekarang '.$this->show($now).').';
        }
        if ($ball->y > 300) {
            return 'Setelah jatuh, bola harus kembali ke atas layout.';
        }

        return null;
    }

    private function bumper(Engine $e): ?string
    {
        $ball = $this->need($e, 'Bola6');
        $bumper = $this->need($e, 'Bumper6');
        $wall = $this->need($e, 'Dinding6');
        $this->variable($e, 'SkorBumper');

        $ball->x = $wall->x;
        $ball->y = $wall->y;
        $e->seconds(0.2);
        if ($this->number($e->vars['SkorBumper']) !== 0.0) {
            return 'Menabrak Dinding tidak boleh memberi poin. Poin hanya untuk tabrakan dengan Bumper.';
        }
        $ball->x = 200;
        $ball->y = 100;
        $e->seconds(0.2);

        $ball->x = $bumper->x;
        $ball->y = $bumper->y;
        $e->seconds(0.2);
        if ($this->number($e->vars['SkorBumper']) !== 100.0) {
            return 'Bola menabrak Bumper harus memberi 100 poin (SkorBumper sekarang '.$this->show($e->vars['SkorBumper']).').';
        }

        return null;
    }

    private function board(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi7');
        $this->need($e, 'Papan7');
        $e->seconds(1.5);
        if ($digi->y > 345) {
            return 'Digi jatuh menembus Papan. Papan harus bisa diinjak dari atas (perilaku Jump-thru).';
        }
        $digi->x = 100;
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

    private function camera(Engine $e): ?string
    {
        $digi = $this->need($e, 'Digi8');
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
        $cannon = $this->need($e, 'Meriam9');
        $base = $e->count('Peluru9');
        $problem = $this->aimAndFire($e, $cannon, 'Peluru9', 520, 120);
        if ($problem !== null) {
            return $problem;
        }
        if ($e->count('Peluru9') !== $base + 1) {
            return 'Satu klik harus memunculkan tepat satu Peluru.';
        }

        return null;
    }

    private function target(Engine $e): ?string
    {
        $cannon = $this->need($e, 'Meriam10');
        $target = $this->need($e, 'Sasaran10');
        $this->variable($e, 'SkorSasaran');
        $base = $e->count('Peluru10');

        $problem = $this->aimAndFire($e, $cannon, 'Peluru10', $target->x, $target->y);
        if ($problem !== null) {
            return $problem;
        }
        $e->seconds(1.5);
        if ($e->count('Sasaran10') !== 0) {
            return 'Sasaran yang tertembak harus hilang.';
        }
        if ($e->count('Peluru10') !== $base) {
            return 'Peluru yang mengenai Sasaran harus ikut hilang.';
        }
        if ($this->number($e->vars['SkorSasaran']) !== 1.0) {
            return 'Setiap Sasaran tertembak, SkorSasaran harus bertambah 1 (sekarang '.$this->show($e->vars['SkorSasaran']).').';
        }

        $e->moveMouse(930, 60);
        $e->tick();
        $e->click(930, 60);
        $e->seconds(3);
        if ($e->count('Peluru10') !== $base) {
            return 'Peluru yang meleset sampai keluar layout harus dihapus (masih ada '.($e->count('Peluru10') - $base).' peluru nyasar).';
        }

        return null;
    }

    // --- Pembantu ----------------------------------------------------------------------------------

    private function aimAndFire(Engine $e, Instance $cannon, string $bulletType, float $mx, float $my): ?string
    {
        $e->moveMouse($mx, $my);
        $e->tick();
        $want = rad2deg(atan2($my - $cannon->y, $mx - $cannon->x));
        $diff = fmod(abs($cannon->degrees() - $want), 360);
        if (min($diff, 360 - $diff) > 6) {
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
