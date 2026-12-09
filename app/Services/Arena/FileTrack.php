<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Exceptions\ArenaException;

/**
 * Track lomba yang editornya berada di luar aplikasi: peserta mengunduh berkas awal,
 * memperbaikinya di editor sendiri, lalu mengunggah hasilnya untuk dinilai otomatis.
 */
interface FileTrack
{
    public function track(): Track;

    /** Ekstensi berkas tanpa titik, misalnya "c3p". */
    public function extension(): string;

    public function missionCount(): int;

    /**
     * Misi tanpa kunci jawaban, aman dikirim ke peserta.
     *
     * @return list<array<string, mixed>>
     */
    public function publicMissions(): array;

    /**
     * @return array<string, mixed>
     */
    public function practiceMission(): array;

    /**
     * Isi berkas awal untuk satu misi. Id -1 adalah misi latihan.
     */
    public function starter(int $missionId): string;

    /**
     * Menilai berkas unggahan peserta. Id -1 adalah misi latihan.
     *
     * @return array{ok: bool, note?: string}
     *
     * @throws ArenaException jika berkas tidak dapat dibaca
     */
    public function assess(string $bytes, int $missionId): array;
}
