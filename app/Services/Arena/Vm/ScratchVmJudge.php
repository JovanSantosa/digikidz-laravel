<?php

declare(strict_types=1);

namespace App\Services\Arena\Vm;

use App\Exceptions\ArenaException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Menilai soal skenario Scratch dengan menjalankan proyek di mesin Scratch resmi (scratch-vm).
 *
 * Proyek peserta tidak pernah dijalankan oleh PHP: project.json dikirim lewat stdin ke skrip
 * Node `resources/js/lib/vm-judge.cjs`, yang memainkan proyek dengan jam virtual (tanpa layar,
 * tanpa berkas, tanpa jaringan) lalu melaporkan hasilnya. Setiap proses dibatasi waktu dan memori.
 */
final class ScratchVmJudge
{
    /** @var list<int> */
    public const MISSIONS = [5, 6, 7, 8, 9];

    public function __construct(
        private readonly string $nodeBinary = 'node',
        private readonly int $timeoutSeconds = 15,
        private readonly ?string $script = null,
    ) {}

    public static function handles(int $missionId): bool
    {
        return in_array($missionId, self::MISSIONS, true);
    }

    /**
     * @param  array<string, mixed>  $project
     * @return array{ok: bool, note?: string}
     */
    public function assess(int|string $missionId, array $project): array
    {
        $json = json_encode($project, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return ['ok' => false];
        }

        $process = new Process([
            $this->nodeBinary,
            '--max-old-space-size=256',
            $this->script ?? base_path('resources/js/lib/vm-judge.cjs'),
            (string) $missionId,
        ], base_path());
        if (PHP_OS_FAMILY === 'Windows') {
            // Node di Windows gagal start tanpa SystemRoot (server bawaan PHP tidak meneruskannya).
            $process->setEnv(['SystemRoot' => getenv('SystemRoot') ?: (getenv('SYSTEMROOT') ?: 'C:\\Windows')]);
        }
        $process->setInput($json);
        $process->setTimeout($this->timeoutSeconds);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return ['ok' => false, 'note' => 'Proyek berjalan terlalu lama saat dinilai. Periksa perulangan tanpa henti.'];
        } catch (\Throwable $e) {
            Log::error('Penilai Scratch gagal dijalankan: '.$e->getMessage());

            throw $this->notReady();
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput()))));
        $last = $lines === [] ? null : json_decode((string) end($lines), true);
        if (! is_array($last) || ! array_key_exists('ok', $last)) {
            Log::error('Penilai Scratch tidak memberi hasil.', ['stderr' => mb_substr($process->getErrorOutput(), 0, 500), 'code' => $process->getExitCode()]);

            throw $this->notReady();
        }

        $result = ['ok' => (bool) $last['ok']];
        if (isset($last['note']) && is_string($last['note']) && $last['note'] !== '') {
            $result['note'] = mb_substr($last['note'], 0, 300);
        }

        return $result;
    }

    private function notReady(): ArenaException
    {
        return new ArenaException('Penilai Scratch belum siap di server. Coba simpan lagi sebentar lagi.', 503);
    }
}
