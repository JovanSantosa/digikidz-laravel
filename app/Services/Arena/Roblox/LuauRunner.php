<?php

declare(strict_types=1);

namespace App\Services\Arena\Roblox;

use App\Exceptions\ArenaException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Menjalankan program uji Luau memakai CLI `luau` resmi dari Roblox.
 *
 * Luau tidak punya akses berkas maupun perintah sistem (tidak ada io dan os.execute), dan
 * setiap proses dibatasi waktu. Hasil dilaporkan lewat token acak yang tidak bisa ditebak
 * skrip peserta karena dibuat baru untuk setiap proses. Beberapa program dijalankan paralel.
 */
final class LuauRunner
{
    private const MAX_PARALLEL = 4;

    public function __construct(
        private readonly string $binary = 'luau',
        private readonly int $timeoutSeconds = 5,
    ) {}

    private ?bool $ready = null;

    public function available(): bool
    {
        return $this->ready ??= $this->probe();
    }

    private function probe(): bool
    {
        try {
            $process = new Process([$this->binary, '--help']);
            $process->setTimeout(5);
            $process->run();

            return $process->getExitCode() === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<int, array{program: string, token: string}>  $jobs
     * @return array<int, array{ok: bool, note?: string}>
     */
    public function runMany(array $jobs): array
    {
        if (! $this->available()) {
            throw $this->notReady();
        }

        $results = [];
        /** @var array<int, array{process: Process, path: string, token: string}> $running */
        $running = [];
        $queue = array_keys($jobs);

        try {
            while ($queue !== [] || $running !== []) {
                while ($queue !== [] && count($running) < self::MAX_PARALLEL) {
                    $key = array_shift($queue);
                    $running[$key] = $this->start($jobs[$key]);
                }

                foreach ($running as $key => $entry) {
                    try {
                        $entry['process']->checkTimeout();
                    } catch (ProcessTimedOutException) {
                        $results[$key] = ['ok' => false, 'note' => 'Skrip berjalan terlalu lama. Periksa perulangan yang tidak pernah berhenti.'];
                        $this->finish($entry);
                        unset($running[$key]);

                        continue;
                    }

                    if (! $entry['process']->isRunning()) {
                        $results[$key] = $this->interpret($entry);
                        $this->finish($entry);
                        unset($running[$key]);
                    }
                }

                if ($running !== []) {
                    usleep(5000);
                }
            }
        } finally {
            foreach ($running as $entry) {
                $this->finish($entry);
            }
        }

        ksort($results);

        return $results;
    }

    /**
     * @return array{ok: bool, note?: string}
     */
    public function run(string $program, string $token): array
    {
        return $this->runMany([0 => ['program' => $program, 'token' => $token]])[0];
    }

    /**
     * @param  array{program: string, token: string}  $job
     * @return array{process: Process, path: string, token: string}
     */
    private function start(array $job): array
    {
        $path = tempnam(sys_get_temp_dir(), 'luau_');
        if ($path === false) {
            throw $this->notReady();
        }
        file_put_contents($path, $job['program']);

        $process = new Process([$this->binary, $path]);
        $process->setTimeout($this->timeoutSeconds);

        try {
            $process->start();
        } catch (\Throwable) {
            @unlink($path);
            throw $this->notReady();
        }

        return ['process' => $process, 'path' => $path, 'token' => $job['token']];
    }

    /**
     * @param  array{process: Process, path: string, token: string}  $entry
     */
    private function finish(array $entry): void
    {
        if ($entry['process']->isRunning()) {
            $entry['process']->stop(0);
        }
        @unlink($entry['path']);
    }

    /**
     * @param  array{process: Process, path: string, token: string}  $entry
     * @return array{ok: bool, note?: string}
     */
    private function interpret(array $entry): array
    {
        $process = $entry['process'];
        if ($process->getExitCode() === 127) {
            throw $this->notReady();
        }

        $output = $process->getOutput();
        $token = $entry['token'];
        if (str_contains($output, $token.'PASS')) {
            return ['ok' => true];
        }
        $position = strpos($output, $token.'FAIL|');
        if ($position !== false) {
            $note = trim((string) strtok(substr($output, $position + strlen($token) + 5), "\n"));

            return $note === '' ? ['ok' => false] : ['ok' => false, 'note' => mb_substr($note, 0, 300)];
        }

        $error = str_replace([$entry['path'], str_replace('\\', '/', $entry['path'])], 'penilai', $process->getErrorOutput().$output);
        $first = mb_substr(trim((string) strtok($error, "\n")), 0, 160);

        return ['ok' => false, 'note' => $first === '' ? 'Misi ini tidak dapat dijalankan oleh penilai.' : 'Penilai berhenti: '.$first];
    }

    private function notReady(): ArenaException
    {
        return new ArenaException('Penilai Roblox belum siap. Hubungi panitia.', 503);
    }
}
