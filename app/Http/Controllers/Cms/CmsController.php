<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Meidac\ExaminationTree;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Dasar controller CMS: semua request ke backend memakai token petugas (guard `cms`).
 */
abstract class CmsController extends Controller
{
    /** Jumlah baris per halaman pada tabel CMS. */
    protected const PER_PAGE = 15;

    private const GROUPED_DOWN_KEY = 'meidac:grouped-unavailable';

    protected readonly MeidacApi $api;

    public function __construct(MeidacApi $api)
    {
        $this->api = $api->as('cms');
    }

    /**
     * Ambil filter dari query string, hanya key yang diizinkan.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    protected function filters(Request $request, array $keys): array
    {
        return collect($request->only($keys))
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->map(fn ($value) => (string) $value)
            ->all();
    }

    /**
     * Pohon checklist untuk isi paket: tanpa unit Treadmill, karena Treadmill diatur sebagai
     * tambahan berbayar (centang + nominal) di form paket, bukan bagian isi paket.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function packageChecklistTree(?int $packageId = null): array
    {
        return array_values(array_filter(
            $this->examinationTree($packageId),
            fn (array $unit) => ! preg_match('/treadmill/i', ($unit['name'] ?? '').' '.($unit['code'] ?? '')),
        ));
    }

    /**
     * Pohon checklist pemeriksaan (GET /api/v1/examinations/grouped).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function examinationTree(?int $packageId = null, string $status = 'ACTIVE'): array
    {
        // Bila endpoint grouped baru saja gagal, langsung pakai cadangan (hemat ±2 detik).
        if (! Cache::has(self::GROUPED_DOWN_KEY)) {
            try {
                $response = $this->api->cachedGet('examinations/grouped', ['status' => $status, 'packageId' => $packageId]);

                return ExaminationTree::normalize($response->array());
            } catch (MeidacApiException $exception) {
                if ($exception->isUnauthorized()) {
                    throw $exception;
                }

                Cache::put(self::GROUPED_DOWN_KEY, true, now()->addMinutes(5));

                // Endpoint grouped sempat membalas 500 di server dev. Agar form tetap bisa
                // dipakai, pohon checklist disusun dari daftar item (GET /examinations).
                Log::warning('examinations/grouped gagal, memakai daftar item sebagai cadangan.', [
                    'status' => $exception->status,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return ExaminationTree::fromExaminations(
            $this->allExaminations($status),
            $packageId ? $this->packageExaminationIds($packageId) : [],
        );
    }

    /**
     * Semua item pemeriksaan (GET /api/v1/examinations, semua halaman).
     *
     * @return array<int, array<string, mixed>>
     */
    private function allExaminations(string $status): array
    {
        $items = [];
        $page = 1;

        do {
            $result = $this->api->cachedGet('examinations', [
                'status' => $status === 'ALL' ? null : $status,
                'sortBy' => 'sortOrder',
                'sortOrder' => 'asc',
                'limit' => 100,
                'page' => $page,
            ])->paginated();

            $items = [...$items, ...$result['items']];
            $page++;
        } while ($page <= $result['meta']['totalPages'] && $page <= 20);

        return $items;
    }

    /**
     * ID item yang tercentang pada paket (dari GET /api/v1/mcu-packages/{id}).
     *
     * @return array<int, int>
     */
    private function packageExaminationIds(int $packageId): array
    {
        $examinations = $this->api->get("mcu-packages/{$packageId}")->array()['examinations'] ?? [];

        return array_map(fn ($item) => (int) ($item['id'] ?? 0), is_array($examinations) ? $examinations : []);
    }
}
