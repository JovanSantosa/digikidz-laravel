<?php

declare(strict_types=1);

namespace App\Services\Arena;

use App\Exceptions\ArenaException;

/**
 * Track unggah berkas yang seluruh misinya ada dalam satu berkas: peserta mengunduh satu peta,
 * memperbaikinya, lalu mengunggah berkas yang sama. Satu unggahan menilai semua misi sekaligus.
 */
interface BundleFileTrack extends FileTrack
{
    /** Berkas lomba berisi semua misi. */
    public function bundleStarter(): string;

    /** Berkas latihan kecil untuk mencoba alur unduh, perbaiki, dan unggah. */
    public function practiceStarter(): string;

    /** Berkas kunci jawaban panitia (semua bug sudah diperbaiki). */
    public function solution(): string;

    /**
     * Menilai seluruh misi dari satu berkas, urut sesuai misi.
     *
     * @return list<array{ok: bool, note?: string}>
     *
     * @throws ArenaException jika berkas tidak dapat dibaca
     */
    public function assessBundle(string $bytes): array;
}
