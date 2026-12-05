<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ArenaException;
use App\Services\Arena\ArenaService;
use App\Services\Arena\MissionCatalog;
use App\Services\Arena\Sb3Reader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ArenaApiController extends Controller
{
    public function __construct(
        private readonly ArenaService $arena,
        private readonly MissionCatalog $catalog,
    ) {}

    public function handle(Request $request): JsonResponse|Response
    {
        $originHeader = $request->header('Origin');
        if (is_string($originHeader) && $originHeader !== '') {
            $parsedOrigin = parse_url($originHeader);
            $originScheme = $parsedOrigin['scheme'] ?? '';
            $originHost = $parsedOrigin['host'] ?? '';
            $originPort = isset($parsedOrigin['port']) ? ':'.$parsedOrigin['port'] : '';
            $actualOrigin = $originScheme.'://'.$originHost.$originPort;

            $protoHeader = $request->header('X-Forwarded-Proto');
            $proto = is_string($protoHeader) && $protoHeader !== ''
                ? trim(explode(',', $protoHeader)[0])
                : $request->getScheme();
            $expectedOrigin = $proto.'://'.$request->getHttpHost();

            if ($actualOrigin !== $expectedOrigin) {
                return $this->fail('Asal permintaan tidak sesuai.', 403);
            }
        }

        $contentType = strtolower(trim(explode(';', (string) $request->header('Content-Type', ''))[0]));
        $binary = $contentType === 'application/x.scratch.sb3';

        if ($binary) {
            if ((int) $request->header('Content-Length', '0') > Sb3Reader::MAX_PROJECT_BYTES) {
                return $this->fail('Ukuran proyek melebihi 12 MB.', 413);
            }
            $missionRaw = $request->header('x-mission');
            $revisionRaw = $request->header('x-revision');
            $body = [
                'action' => 'save',
                'code' => $request->header('x-participant-code'),
                'id' => is_numeric($missionRaw) ? (int) $missionRaw : null,
                'revision' => is_numeric($revisionRaw) ? (int) $revisionRaw : null,
            ];
        } else {
            $decoded = json_decode($request->getContent(), true);
            if (! is_array($decoded)) {
                return $this->fail('Data tidak terbaca.');
            }
            $body = $decoded;
        }

        $action = $body['action'] ?? null;

        try {
            if (in_array($action, ['issue', 'list', 'download'], true)) {
                $adminKey = (string) config('arena.admin_key', '');
                if ($adminKey === '' || $request->header('x-arena-key') !== $adminKey) {
                    return $this->fail('Kunci panitia belum sesuai.', 403);
                }

                if ($action === 'list') {
                    return $this->reply($this->arena->listEntries());
                }

                if ($action === 'download') {
                    $code = $body['code'] ?? null;
                    $id = $body['id'] ?? null;
                    if (! is_string($code) || ! is_int($id) || $this->catalog->find($id) === null) {
                        return $this->fail('Permintaan unduh tidak valid.');
                    }

                    $bytes = $this->arena->getProjectBytes($code, $id, true);

                    return response($bytes, 200, [
                        'Content-Type' => 'application/x.scratch.sb3',
                        'Cache-Control' => 'no-store',
                    ]);
                }

                if (! is_string($body['roster'] ?? null)) {
                    return $this->fail('Tempel dua kolom nama dan kode. Muat ulang jika formulir masih memakai format lama.');
                }
                if (! is_int($body['minutes'] ?? null)) {
                    return $this->fail('Isi durasi 1–1440 menit.');
                }

                return $this->reply($this->arena->issueRoster($body['roster'], $body['minutes']));
            }

            if (! in_array($action, ['open', 'start', 'save', 'finish', 'project'], true)
                || ! is_string($body['code'] ?? null)) {
                return $this->fail('Permintaan tidak sesuai.');
            }

            $code = $body['code'];

            if ($action === 'project') {
                $id = $body['id'] ?? null;
                if (! is_int($id) || $this->catalog->find($id) === null) {
                    return $this->fail('Misi tidak ditemukan.', 404);
                }
                $bytes = $this->arena->getProjectBytes($code, $id, false);

                return response($bytes, 200, [
                    'Content-Type' => 'application/x.scratch.sb3',
                    'Cache-Control' => 'no-store',
                ]);
            }

            if ($action === 'open') {
                return $this->reply($this->arena->openParticipant($code));
            }

            if ($action === 'start') {
                return $this->reply($this->arena->startParticipant($code));
            }

            $revision = $body['revision'] ?? null;
            if (! is_int($revision)) {
                return $this->fail('Data berubah di tab lain. Muat ulang halaman sebelum melanjutkan.', 409);
            }

            if ($action === 'save') {
                $id = $body['id'] ?? null;
                if (! is_int($id) || $this->catalog->find($id) === null) {
                    return $this->fail('Misi tidak valid.');
                }

                if ($binary) {
                    return $this->reply($this->arena->saveBinary($code, $id, $revision, $request->getContent()));
                }

                return $this->reply($this->arena->saveProgram($code, $id, $revision, $body['program'] ?? null));
            }

            return $this->reply($this->arena->finishParticipant($code, $revision));
        } catch (ArenaException $e) {
            return $this->fail($e->getMessage(), $e->status);
        }
    }

    private function reply(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store']);
    }

    private function fail(string $message, int $status = 400): JsonResponse
    {
        return $this->reply(['error' => $message], $status);
    }
}
