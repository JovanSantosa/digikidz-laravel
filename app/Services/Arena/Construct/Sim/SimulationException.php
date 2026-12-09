<?php

declare(strict_types=1);

namespace App\Services\Arena\Construct\Sim;

use RuntimeException;

/**
 * Kesalahan saat menjalankan proyek peserta di mesin tiruan (rumus rusak, objek tidak ada, dan sebagainya).
 */
final class SimulationException extends RuntimeException {}
