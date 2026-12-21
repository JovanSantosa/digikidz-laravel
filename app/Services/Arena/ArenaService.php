<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Exceptions\ArenaException;
use App\Models\Entry;
use App\Services\Arena\Vm\ScratchVmJudge;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ArenaService
{
    private ?\Collator $collator = null;

    public function __construct(
        private readonly MissionCatalog $catalog,
        private readonly BlockGrader $grader,
        private readonly Sb3Reader $sb3Reader,
        private readonly ScratchJudge $scratchJudge,
        private readonly RosterParser $rosterParser,
        private readonly TrackRegistry $tracks,
        private readonly ScratchVmJudge $vmJudge,
        private readonly PracticeMissionCatalog $practiceCatalog,
    ) {}

    public function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /**
     * @return list<bool>
     */
    public function grades(Entry $row): array
    {
        if (is_array($row->checks)) {
            return array_map(static fn (mixed $v): bool => (bool) $v, $row->checks);
        }

        $fileTrack = $this->tracks->file($row->track, $row->mode);
        if ($fileTrack !== null) {
            return array_fill(0, $fileTrack->missionCount(), false);
        }

        $missions = $this->catalogFor($row)->missions();
        $answers = is_array($row->answers) ? $row->answers : [];
        if ($answers === []) {
            return array_fill(0, count($missions), false);
        }

        return array_map(
            fn (array $m): bool => array_key_exists($m['id'], $answers)
                && $this->graderFor($row)->pass($m['id'], $answers[$m['id']]),
            $missions,
        );
    }

    public function deadline(Entry $row): ?int
    {
        return $row->started === null ? null : $row->started + ($row->limit_minutes * 60000);
    }

    /**
     * @return array<string, mixed>
     */
    public function display(Entry $row, int $now, bool $includeAnswers = true): array
    {
        $endsAt = $this->deadline($row);
        $timedOut = $row->finished === null && $endsAt !== null && $now >= $endsAt;
        $finished = $timedOut ? $endsAt : $row->finished;
        $checks = $finished !== null ? $this->grades($row) : null;

        $payload = [
            'code' => $row->code,
            'name' => $row->name,
            'limitMinutes' => $row->limit_minutes,
            'started' => $row->started,
            'deadline' => $endsAt,
            'finished' => $finished,
            'timedOut' => $timedOut,
            'checks' => $checks,
            'score' => $checks !== null ? count(array_filter($checks)) : null,
            'revision' => $row->revision,
            'now' => $now,
            'track' => $row->track,
            'mode' => $row->mode,
            'missionCount' => $this->missionCount($row),
        ];

        if ($this->tracks->file($row->track, $row->mode) === null) {
            $payload['currentMission'] = $row->current_mission;
            $payload['missionTimes'] = $this->missionTimes($row);
            if ($includeAnswers && ArenaMode::fromEntry($row->mode) === ArenaMode::Practice) {
                $payload['practiceMissions'] = $this->catalogFor($row)->missions();
            }
        }

        if ($includeAnswers) {
            $answers = is_array($row->answers) ? $row->answers : [];
            $fileTrack = $this->tracks->file($row->track, $row->mode);
            if ($fileTrack instanceof BundleFileTrack && $finished === null && isset($answers[0]) && is_array($answers[0])) {
                unset($answers[0]['notes']);
            }
            $payload['answers'] = (object) $answers;

            if ($fileTrack !== null) {
                $payload['trackInfo'] = [
                    'label' => $fileTrack->track()->label(),
                    'extension' => $fileTrack->extension(),
                    'bundle' => $fileTrack instanceof BundleFileTrack,
                    'missions' => $fileTrack->publicMissions(),
                    'practice' => $fileTrack->practiceMission(),
                ];
            }
        }

        return $payload;
    }

    /**
     * @return array{entries: list<array<string, mixed>>, now: int}
     */
    public function listEntries(): array
    {
        $now = $this->nowMs();
        $rows = Entry::query()
            ->select(['code', 'name', 'track', 'mode', 'limit_minutes', 'started', 'finished', 'revision', 'score', 'checks', 'answers', 'current_mission', 'mission_times'])
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $missions = $this->catalogFor($row)->missions();
            $answers = is_array($row->answers) ? $row->answers : [];
            $sb3Missions = [];
            foreach ($missions as $m) {
                if (($answers[$m['id']]['format'] ?? null) === 'sb3') {
                    $sb3Missions[] = $m['id'];
                }
            }
            $fileTrack = $this->tracks->file($row->track, $row->mode);
            $uploadMissions = [];
            if ($fileTrack !== null) {
                foreach (array_keys($answers) as $missionId) {
                    if (($answers[$missionId]['format'] ?? null) === $fileTrack->extension()) {
                        $uploadMissions[] = (int) $missionId;
                    }
                }
                sort($uploadMissions);
            }

            $item = $this->display($row, $now, false);
            $item['sb3Missions'] = $sb3Missions;
            $item['uploadMissions'] = $uploadMissions;
            $item['missionCount'] = $this->missionCount($row);
            $entries[] = $item;
        }

        usort($entries, function (array $a, array $b): int {
            if ($a['finished'] === null || $b['finished'] === null) {
                $nullCmp = ($a['finished'] === null ? 1 : 0) <=> ($b['finished'] === null ? 1 : 0);

                return $nullCmp !== 0 ? $nullCmp : $this->compareIndonesian($a['name'], $b['name']);
            }

            $scoreCmp = ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }

            $durationCmp = ($a['finished'] - $a['started']) <=> ($b['finished'] - $b['started']);
            if ($durationCmp !== 0) {
                return $durationCmp;
            }

            return $this->compareIndonesian($a['name'], $b['name']);
        });

        return [
            'entries' => $entries,
            'now' => $now,
            'tracks' => $this->trackSummaries(),
            'practiceScratch' => array_map(
                static fn (array $m): array => ['id' => $m['id'], 'title' => $m['title'], 'titleEn' => $m['titleEn'] ?? $m['title']],
                $this->practiceCatalog->missions(),
            ),
        ];
    }

    /**
     * @return array<string, array{label: string, extension: string, missions: list<array<string, mixed>>, bundle: bool}>
     */
    private function trackSummaries(): array
    {
        $summaries = [];
        foreach ($this->tracks->fileTracks() as $fileTrack) {
            $summaries[$fileTrack->track()->value] = [
                'label' => $fileTrack->track()->label(),
                'extension' => $fileTrack->extension(),
                'missions' => $fileTrack->publicMissions(),
                'bundle' => $fileTrack instanceof BundleFileTrack,
                'practiceMissions' => $this->tracks->file($fileTrack->track()->value, ArenaMode::Practice->value)?->publicMissions() ?? [],
            ];
        }

        return $summaries;
    }

    /**
     * @return array{entries: list<array<string, mixed>>, now: int, added: int}
     */
    public function issueRoster(string $roster, int $minutes, string $track = 'scratch', string $mode = 'lomba'): array
    {
        if (ArenaMode::tryFrom($mode) === null) {
            throw new ArenaException('Jenis sesi tidak dikenal.');
        }
        if ($minutes < 1 || $minutes > 1440) {
            throw new ArenaException('Isi durasi 1–1440 menit.');
        }
        if (Track::tryFrom($track) === null) {
            throw new ArenaException('Track lomba tidak dikenal.');
        }

        $parsed = $this->rosterParser->parse($roster);
        $codes = array_column($parsed, 'code');

        $conflicts = [];
        foreach (array_chunk($codes, 200) as $codeChunk) {
            $chunkConflicts = Entry::query()->whereIn('code', $codeChunk)->pluck('code')->all();
            if ($chunkConflicts !== []) {
                array_push($conflicts, ...$chunkConflicts);
            }
        }
        if ($conflicts !== []) {
            throw new ArenaException('Kode sudah terdaftar: '.implode(', ', $conflicts).'. Daftar ini belum ditambahkan.', 409);
        }

        $rows = array_map(static fn (array $entry): array => [
            'name' => $entry['name'],
            'code' => $entry['code'],
            'track' => $track,
            'mode' => $mode,
            'limit_minutes' => $minutes,
            'answers' => '{}',
            'revision' => 0,
        ], $parsed);

        try {
            DB::transaction(static function () use ($rows): void {
                foreach (array_chunk($rows, 100) as $chunk) {
                    Entry::query()->insert($chunk);
                }
            });
        } catch (QueryException $e) {
            $msg = $e->getMessage();
            if (($e->errorInfo[1] ?? null) === 1062 || str_contains($msg, 'Duplicate entry') || str_contains($msg, 'UNIQUE constraint')) {
                throw new ArenaException('Ada kode yang baru saja didaftarkan. Perbarui rekap dan cek kembali daftar.', 409);
            }
            throw $e;
        }

        return [
            ...$this->listEntries(),
            'added' => count($parsed),
        ];
    }

    /**
     * Menghapus peserta beserta semua berkas unggahannya.
     *
     * @param  list<mixed>  $codes
     * @return array{entries: list<array<string, mixed>>, now: int, deleted: int}
     */
    public function deleteEntries(array $codes): array
    {
        $normalized = array_values(array_unique(array_map(
            static fn (mixed $code): string => is_string($code) ? strtoupper(trim($code)) : '',
            $codes,
        )));
        $normalized = array_values(array_filter($normalized, static fn (string $code): bool => $code !== ''));

        if ($normalized === [] || count($normalized) > 1000) {
            throw new ArenaException('Pilih 1–1000 peserta yang akan dihapus.');
        }

        $deleted = 0;
        foreach (array_chunk($normalized, 200) as $chunk) {
            $deleted += Entry::query()->whereIn('code', $chunk)->delete();
        }

        $disk = Storage::disk($this->diskName());
        foreach ($normalized as $code) {
            try {
                $disk->deleteDirectory('projects/'.$code);
            } catch (\Throwable) {
            }
        }

        return [
            ...$this->listEntries(),
            'deleted' => $deleted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function openParticipant(string $rawCode): array
    {
        $row = $this->findOrFail($rawCode);

        return $this->display($row, $this->nowMs());
    }

    /**
     * @return array<string, mixed>
     */
    public function startParticipant(string $rawCode): array
    {
        $row = $this->findOrFail($rawCode);
        $now = $this->nowMs();
        if ($row->started === null) {
            $affected = Entry::query()
                ->where('code', $row->code)
                ->whereNull('started')
                ->update(['started' => $now]);

            if ($affected > 0) {
                $row->started = $now;
            } else {
                $row = $this->findOrFail($row->code);
            }
        }

        return $this->display($row, $now);
    }

    /**
     * @return array<string, mixed>
     */
    public function saveBinary(string $rawCode, int $missionId, int $revision, string $bytes): array
    {
        $row = $this->findOrFail($rawCode);
        $this->ensureScratchTrack($row);
        $now = $this->nowMs();
        $this->ensureActiveAttempt($row, $revision, $now);

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return $this->display($row, $now);
        }

        if (ArenaMode::fromEntry($row->mode) === ArenaMode::Practice) {
            throw new ArenaException('Soal latihan dikerjakan dengan blok, bukan berkas .sb3.');
        }
        if ($this->catalog->find($missionId) === null) {
            throw new ArenaException('Misi tidak valid.');
        }
        $this->ensureCurrentMission($row, $missionId);

        $project = $this->sb3Reader->read($bytes);
        $result = ScratchVmJudge::handles($missionId)
            ? $this->vmJudge->assess($missionId, $project)
            : $this->scratchJudge->assessScratch(
                $project,
                $this->grader->solution($missionId),
                $this->catalog->usesTrace($missionId),
            );

        $disk = Storage::disk($this->diskName());
        $uploaded = 'projects/'.$row->code.'/'.$missionId.'/'.Str::uuid()->toString().'.sb3';
        $disk->put($uploaded, $bytes);

        $answers = is_array($row->answers) ? $row->answers : [];
        $prior = ($answers[$missionId]['format'] ?? null) === 'sb3' ? ($answers[$missionId]['key'] ?? null) : null;

        $entryData = ['format' => 'sb3', 'key' => $uploaded];
        if (! empty($result['note'])) {
            $entryData['note'] = $result['note'];
        }
        $answers[$missionId] = $entryData;

        $checks = $this->grades($row);
        $checks[$missionId] = $result['ok'];
        $score = count(array_filter($checks));

        $affected = $this->guardedUpdate($row->code, $revision, $now, [
            'answers' => json_encode((object) $answers, JSON_UNESCAPED_UNICODE),
            'checks' => json_encode($checks),
            'score' => $score,
        ]);

        if ($affected === 0) {
            try {
                $disk->delete($uploaded);
            } catch (\Throwable) {
            }

            return $this->resolveConflict($row->code);
        }

        if (is_string($prior) && $prior !== '') {
            try {
                $disk->delete($prior);
            } catch (\Throwable) {
            }
        }

        $row->answers = $answers;
        $row->checks = $checks;
        $row->score = $score;
        $row->revision = $revision + 1;

        return $this->display($row, $this->nowMs());
    }

    /**
     * @return array<string, mixed>
     */
    public function saveProgram(string $rawCode, int $missionId, int $revision, mixed $program): array
    {
        $row = $this->findOrFail($rawCode);
        $this->ensureScratchTrack($row);
        $now = $this->nowMs();
        $this->ensureActiveAttempt($row, $revision, $now);

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return $this->display($row, $now);
        }

        $catalog = $this->catalogFor($row);
        $mission = $catalog->find($missionId);
        if ($mission === null) {
            throw new ArenaException('Misi tidak valid.');
        }

        $this->ensureCurrentMission($row, $missionId);

        if ($catalog === $this->catalog && ScratchVmJudge::handles($missionId)) {
            throw new ArenaException('Misi ini dikerjakan di editor Scratch penuh.');
        }

        if (! $catalog->valid($mission, $program)) {
            throw new ArenaException('Susunan blok tidak valid.');
        }

        $answers = is_array($row->answers) ? $row->answers : [];
        if (($answers[$missionId]['format'] ?? null) === 'sb3') {
            throw new ArenaException('Muat ulang untuk menggunakan editor Scratch.', 409);
        }

        $answers[$missionId] = $program;
        $checks = $this->grades($row);
        $checks[$missionId] = $this->graderFor($row)->pass($missionId, $program);
        $score = count(array_filter($checks));

        $affected = $this->guardedUpdate($row->code, $revision, $now, [
            'answers' => json_encode((object) $answers, JSON_UNESCAPED_UNICODE),
            'checks' => json_encode($checks),
            'score' => $score,
        ]);

        if ($affected === 0) {
            return $this->resolveConflict($row->code);
        }

        $row->answers = $answers;
        $row->checks = $checks;
        $row->score = $score;
        $row->revision = $revision + 1;

        return $this->display($row, $this->nowMs());
    }

    /**
     * Menyimpan dan menilai berkas unggahan peserta track Construct atau Roblox.
     *
     * @return array<string, mixed>
     */
    public function saveUpload(string $rawCode, int $missionId, int $revision, string $bytes): array
    {
        $row = $this->findOrFail($rawCode);
        $fileTrack = $this->requireFileTrack($row);
        $now = $this->nowMs();
        $this->ensureActiveAttempt($row, $revision, $now);

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return $this->display($row, $now);
        }

        $bundle = $fileTrack instanceof BundleFileTrack;
        if ($bundle ? $missionId !== 0 : ($missionId < 0 || $missionId >= $fileTrack->missionCount())) {
            throw new ArenaException('Misi tidak valid.');
        }

        $disk = Storage::disk($this->diskName());
        $answers = is_array($row->answers) ? $row->answers : [];
        $entryData = ['format' => $fileTrack->extension(), 'at' => $now];

        if ($fileTrack instanceof BundleFileTrack) {
            $results = $fileTrack->assessBundle($bytes);
            $checks = array_map(static fn (array $result): bool => $result['ok'], $results);
            $entryData['notes'] = array_map(static fn (array $result): string => (string) ($result['note'] ?? ''), $results);
            $entryData['missing'] = array_values(array_keys(array_filter(
                $results,
                static fn (array $result): bool => str_starts_with((string) ($result['note'] ?? ''), 'Rumah "'),
            )));
        } else {
            $result = $fileTrack->assess($bytes, $missionId);
            $checks = $this->grades($row);
            $checks[$missionId] = $result['ok'];
            if (! empty($result['note'])) {
                $entryData['note'] = $result['note'];
            }
        }

        $uploaded = 'projects/'.$row->code.'/'.($bundle ? 'bundle' : $missionId).'/'.Str::uuid()->toString().'.'.$fileTrack->extension();
        $disk->put($uploaded, $bytes);
        $entryData['key'] = $uploaded;

        $prior = ($answers[$missionId]['format'] ?? null) === $fileTrack->extension() ? ($answers[$missionId]['key'] ?? null) : null;
        $answers[$missionId] = $entryData;
        $score = count(array_filter($checks));

        $affected = $this->guardedUpdate($row->code, $revision, $now, [
            'answers' => json_encode((object) $answers, JSON_UNESCAPED_UNICODE),
            'checks' => json_encode($checks),
            'score' => $score,
        ]);

        if ($affected === 0) {
            try {
                $disk->delete($uploaded);
            } catch (\Throwable) {
            }

            return $this->resolveConflict($row->code);
        }

        if (is_string($prior) && $prior !== '') {
            try {
                $disk->delete($prior);
            } catch (\Throwable) {
            }
        }

        $row->answers = $answers;
        $row->checks = $checks;
        $row->score = $score;
        $row->revision = $revision + 1;

        return $this->display($row, $this->nowMs());
    }

    /**
     * Menilai berkas latihan tanpa menyimpannya, supaya peserta bisa mengecek alur kerja
     * editor dan unggah sebelum timer dimulai.
     *
     * @return array{ok: bool, note?: string}
     */
    public function assessPractice(string $rawCode, string $bytes): array
    {
        $row = $this->findOrFail($rawCode);

        return $this->requireFileTrack($row)->assess($bytes, -1);
    }

    /**
     * Berkas awal untuk satu misi. Misi lomba baru terbuka setelah timer dimulai,
     * sedangkan latihan (id -1) selalu terbuka. Berkas di storage menggantikan
     * berkas buatan sistem: starters/{track}/{id}.{ext}, atau practice untuk latihan.
     *
     * @return array{bytes: string, extension: string}
     */
    public function starterFile(string $rawCode, int $missionId): array
    {
        $row = $this->findOrFail($rawCode);
        $fileTrack = $this->requireFileTrack($row);

        if ($missionId !== -1) {
            if ($row->started === null) {
                throw new ArenaException('Mulai lomba terlebih dahulu.');
            }
            if ($fileTrack instanceof BundleFileTrack ? $missionId !== 0 : ($missionId < 0 || $missionId >= $fileTrack->missionCount())) {
                throw new ArenaException('Misi tidak ditemukan.', 404);
            }
        }

        $extension = $fileTrack->extension();
        $name = $missionId === -1 ? 'practice' : ($fileTrack instanceof BundleFileTrack ? 'bundle' : (string) $missionId);
        $folder = $fileTrack->track()->value.(ArenaMode::fromEntry($row->mode) === ArenaMode::Practice ? '-latihan' : '');
        $override = 'starters/'.$folder.'/'.$name.'.'.$extension;
        $disk = Storage::disk($this->diskName());
        if ($disk->exists($override)) {
            $stored = $disk->get($override);
            if (is_string($stored) && $stored !== '') {
                return ['bytes' => $stored, 'extension' => $extension];
            }
        }

        return ['bytes' => $fileTrack->starter($missionId), 'extension' => $extension];
    }

    /**
     * Berkas kunci jawaban panitia untuk track berkas tunggal (dipakai menguji penilai di editor).
     */
    public function solutionFile(string $track, string $mode = 'lomba'): string
    {
        $fileTrack = $this->tracks->file($track, $mode);
        if (! $fileTrack instanceof BundleFileTrack) {
            throw new ArenaException('Track ini tidak punya berkas kunci jawaban.', 404);
        }

        return $fileTrack->solution();
    }

    /**
     * Pindah ke misi berikutnya. Peserta Scratch hanya bisa maju: misi yang sudah dilewati terkunci,
     * dan waktu masuk setiap misi dicatat.
     *
     * @return array<string, mixed>
     */
    public function advanceMission(string $rawCode, int $revision): array
    {
        $row = $this->findOrFail($rawCode);
        $this->ensureScratchTrack($row);
        $now = $this->nowMs();
        $this->ensureActiveAttempt($row, $revision, $now);

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return $this->display($row, $now);
        }

        $next = $row->current_mission + 1;
        if ($next >= $this->missionCount($row)) {
            throw new ArenaException('Ini misi terakhir. Kumpulkan jawabanmu untuk mengakhiri lomba.');
        }

        $times = is_array($row->mission_times) ? $row->mission_times : [];
        $times[$next] = $now;

        $affected = $this->guardedUpdate($row->code, $revision, $now, [
            'current_mission' => $next,
            'mission_times' => json_encode((object) $times),
        ]);

        if ($affected === 0) {
            return $this->resolveConflict($row->code);
        }

        $row->current_mission = $next;
        $row->mission_times = $times;
        $row->revision = $revision + 1;

        return $this->display($row, $this->nowMs());
    }

    /**
     * @return array<string, mixed>
     */
    public function finishParticipant(string $rawCode, int $revision): array
    {
        $row = $this->findOrFail($rawCode);
        $now = $this->nowMs();
        $this->ensureActiveAttempt($row, $revision, $now);

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return $this->display($row, $now);
        }

        $checks = $this->grades($row);
        $score = count(array_filter($checks));
        $affected = $this->guardedUpdate($row->code, $revision, $now, [
            'finished' => $now,
            'checks' => json_encode($checks),
            'score' => $score,
        ]);

        if ($affected === 0) {
            return $this->resolveConflict($row->code);
        }

        $row->finished = $now;
        $row->checks = $checks;
        $row->score = $score;
        $row->revision = $revision + 1;

        return $this->display($row, $this->nowMs());
    }

    public function getProjectBytes(string $rawCode, int $missionId, bool $forAdmin = false): string
    {
        $code = strtoupper(trim($rawCode));
        $row = Entry::query()->where('code', $code)->first();
        if ($row === null) {
            throw new ArenaException(
                $forAdmin ? 'Peserta tidak ditemukan.' : 'Kode peserta belum ditemukan. Periksa kembali kode dari panitia.',
                404,
            );
        }

        $answers = is_array($row->answers) ? $row->answers : [];
        $ref = $answers[$missionId] ?? null;
        $format = $ref['format'] ?? null;
        $knownFormat = $format === 'sb3' || $format === $this->tracks->file($row->track, $row->mode)?->extension();
        if (! $knownFormat || ! is_string($ref['key'] ?? null)) {
            throw new ArenaException(
                $forAdmin ? 'Berkas .sb3 untuk misi ini tidak ditemukan.' : 'Proyek tersimpan tidak ditemukan.',
                404,
            );
        }

        $disk = Storage::disk($this->diskName());
        if (! $disk->exists($ref['key'])) {
            throw new ArenaException('Proyek tersimpan tidak ditemukan.', 404);
        }

        $bytes = $disk->get($ref['key']);
        if ($bytes === null) {
            throw new ArenaException('Proyek tersimpan tidak ditemukan.', 404);
        }

        return $bytes;
    }

    public function downloadMime(string $rawCode): string
    {
        $row = Entry::query()->where('code', strtoupper(trim($rawCode)))->first();

        return $row !== null && $this->tracks->file($row->track, $row->mode) !== null
            ? 'application/octet-stream'
            : 'application/x.scratch.sb3';
    }

    /**
     * Waktu masuk tiap misi (ms), null untuk misi yang belum dibuka.
     *
     * @return list<int|null>
     */
    private function missionTimes(Entry $row): array
    {
        $stored = is_array($row->mission_times) ? $row->mission_times : [];
        $times = [];
        foreach ($this->catalogFor($row)->missions() as $index => $mission) {
            $times[] = match (true) {
                $index === 0 => $row->started,
                isset($stored[$index]) => (int) $stored[$index],
                default => null,
            };
        }

        return $times;
    }

    private function catalogFor(Entry $row): MissionCatalog
    {
        return ArenaMode::fromEntry($row->mode) === ArenaMode::Practice ? $this->practiceCatalog : $this->catalog;
    }

    private function graderFor(Entry $row): BlockGrader
    {
        return ArenaMode::fromEntry($row->mode) === ArenaMode::Practice
            ? new BlockGrader($this->practiceCatalog, PracticeMissionCatalog::FIXES)
            : $this->grader;
    }

    private function missionCount(Entry $row): int
    {
        return $this->tracks->file($row->track, $row->mode)?->missionCount() ?? count($this->catalogFor($row)->missions());
    }

    private function ensureCurrentMission(Entry $row, int $missionId): void
    {
        if ($missionId < $row->current_mission) {
            throw new ArenaException('Misi ini sudah dilewati dan terkunci. Lanjutkan ke misi yang sedang aktif.', 409);
        }

        if ($missionId > $row->current_mission) {
            throw new ArenaException('Misi ini belum dibuka. Selesaikan misi yang sedang aktif lebih dulu.', 409);
        }
    }

    private function ensureScratchTrack(Entry $row): void
    {
        if ($this->tracks->file($row->track, $row->mode) !== null) {
            throw new ArenaException('Peserta ini mengikuti track lomba lain.', 409);
        }
    }

    private function requireFileTrack(Entry $row): FileTrack
    {
        return $this->tracks->file($row->track, $row->mode)
            ?? throw new ArenaException('Peserta ini tidak mengikuti track unggah berkas.', 409);
    }

    private function findOrFail(string $rawCode): Entry
    {
        $code = strtoupper(trim($rawCode));
        $row = Entry::query()->where('code', $code)->first();
        if ($row === null) {
            throw new ArenaException('Kode peserta belum ditemukan. Periksa kembali kode dari panitia.', 404);
        }

        return $row;
    }

    private function ensureActiveAttempt(Entry $row, int $revision, int $now): void
    {
        if ($row->started === null) {
            throw new ArenaException('Mulai lomba terlebih dahulu.');
        }

        if ($row->finished !== null || $now >= $this->deadline($row)) {
            return;
        }

        if ($row->revision !== $revision) {
            throw new ArenaException('Data berubah di tab lain. Muat ulang halaman sebelum melanjutkan.', 409);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveConflict(string $code): array
    {
        $current = $this->display($this->findOrFail($code), $this->nowMs());
        if ($current['finished'] !== null) {
            return $current;
        }

        throw new ArenaException('Data berubah di tab lain. Muat ulang halaman.', 409);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function guardedUpdate(string $code, int $revision, int $now, array $values): int
    {
        $query = Entry::query()
            ->where('code', $code)
            ->where('revision', $revision)
            ->whereNull('finished');

        if (DB::getDriverName() === 'mysql') {
            $query->whereRaw('(UNIX_TIMESTAMP(CURRENT_TIMESTAMP(3)) * 1000) < started + limit_minutes * 60000');
        } else {
            $query->whereRaw('? < started + limit_minutes * 60000', [$now]);
        }

        $values['revision'] = DB::raw('revision + 1');

        return $query->update($values);
    }

    private function diskName(): string
    {
        return (string) config('arena.storage_disk', 'local');
    }

    private function compareIndonesian(string $a, string $b): int
    {
        if ($this->collator === null && class_exists(\Collator::class)) {
            $this->collator = new \Collator('id_ID');
        }

        if ($this->collator !== null) {
            $cmp = $this->collator->compare($a, $b);
            if ($cmp !== false) {
                return $cmp;
            }
        }

        return strnatcasecmp($a, $b);
    }
}
