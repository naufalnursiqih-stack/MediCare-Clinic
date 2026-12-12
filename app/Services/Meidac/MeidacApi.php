<?php

namespace App\Services\Meidac;

use App\Support\ApiSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client HTTP untuk backend MEIDAC (`/api/v1/...`).
 *
 * Contoh:
 *   $api->get('public/companies');                    // tanpa login
 *   $api->as('cms')->get('companies', ['page' => 2]); // memakai token CMS di session
 */
class MeidacApi
{
    private const CACHE_VERSION_KEY = 'meidac:cache-version';

    /**
     * Hanya data master yang sama untuk semua pengguna yang boleh di-cache
     * (perusahaan, paket MCU, item pemeriksaan). Data lain selalu diambil langsung.
     */
    private const CACHEABLE_PATHS = [
        '#^public/(companies|mcu-packages)$#',
        '#^companies$#',
        '#^companies/\d+/mcu-packages$#',
        '#^mcu-packages(/\d+)?$#',
        '#^examinations(/grouped)?$#',
    ];

    private ?string $token = null;

    public function __construct(
        private readonly ApiSession $session,
        private readonly string $baseUrl,
        private readonly int $timeout,
    ) {}

    /**
     * Salinan client yang mengirim token Bearer milik guard `patient` atau `cms`.
     */
    public function as(string $guard): self
    {
        return $this->withToken($this->session->token($guard));
    }

    public function withToken(?string $token): self
    {
        $client = clone $this;
        $client->token = $token;

        return $client;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, array $query = []): ApiResponse
    {
        $query = array_filter($query, fn ($value) => $value !== null && $value !== '');

        return $this->send('get', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $path, array $data = []): ApiResponse
    {
        return $this->send('post', $path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function patch(string $path, array $data = []): ApiResponse
    {
        return $this->send('patch', $path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function put(string $path, array $data = []): ApiResponse
    {
        return $this->send('put', $path, $data);
    }

    /**
     * Mengunduh isi mentah (dipakai untuk berkas openapi.yaml).
     */
    public function raw(string $path): string
    {
        try {
            $response = $this->request()->get($this->url($path));
        } catch (ConnectionException) {
            throw MeidacApiException::unreachable();
        }

        if ($response->failed()) {
            throw $this->toException($response, $response->json() ?? []);
        }

        return $response->body();
    }

    /**
     * Beberapa GET sekaligus secara paralel (backend butuh ±2 detik per request,
     * jadi 4 request paralel ≈ 2 detik, bukan 8 detik).
     *
     * @param  array<string, string|array{0: string, 1?: array<string, mixed>}>  $requests  contoh: ['me' => 'auth/cms/me', 'patients' => ['cms/patients', ['limit' => 1]]]
     * @return array<string, ApiResponse|MeidacApiException>
     */
    public function getMany(array $requests): array
    {
        $responses = Http::pool(fn (Pool $pool) => collect($requests)
            ->map(function (string|array $request, string $key) use ($pool) {
                [$path, $query] = is_array($request) ? [$request[0], $request[1] ?? []] : [$request, []];
                $pending = $pool->as($key)->acceptJson()->timeout($this->timeout);

                return ($this->token ? $pending->withToken($this->token) : $pending)
                    ->get($this->url($path), array_filter($query, fn ($value) => $value !== null && $value !== ''));
            })
            ->values()
            ->all());

        return collect($requests)->mapWithKeys(function ($request, string $key) use ($responses) {
            $response = $responses[$key] ?? null;

            if (! $response instanceof Response) {
                return [$key => MeidacApiException::unreachable()];
            }

            try {
                return [$key => $this->toApiResponse($response)];
            } catch (MeidacApiException $exception) {
                return [$key => $exception];
            }
        })->all();
    }

    /**
     * GET dengan cache singkat untuk data master yang jarang berubah
     * (daftar perusahaan, paket MCU publik, pohon checklist).
     *
     * Cache otomatis dibuang setiap kali ada perubahan data (POST/PATCH/PUT)
     * lewat aplikasi ini.
     *
     * @param  array<string, mixed>  $query
     */
    public function cachedGet(string $path, array $query = [], int $seconds = 300): ApiResponse
    {
        if (! self::isCacheable($path)) {
            return $this->get($path, $query);
        }

        $version = Cache::get(self::CACHE_VERSION_KEY, 1);
        $key = 'meidac:'.$version.':'.md5($path.'|'.json_encode($query));

        $cached = Cache::remember($key, $seconds, function () use ($path, $query) {
            $response = $this->get($path, $query);

            return ['message' => $response->message, 'data' => $response->data, 'meta' => $response->meta];
        });

        return new ApiResponse($cached['message'], $cached['data'], $cached['meta']);
    }

    public static function isCacheable(string $path): bool
    {
        $path = trim($path, '/');

        foreach (self::CACHEABLE_PATHS as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Buang semua cache data master (dipanggil otomatis setelah perubahan data).
     */
    public static function flushCache(): void
    {
        Cache::forever(self::CACHE_VERSION_KEY, ((int) Cache::get(self::CACHE_VERSION_KEY, 1)) + 1);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(string $method, string $path, array $payload): ApiResponse
    {
        try {
            $response = $this->request()->{$method}($this->url($path), $payload);
        } catch (ConnectionException) {
            throw MeidacApiException::unreachable();
        }

        $result = $this->toApiResponse($response);

        if ($method !== 'get' && ! str_starts_with($path, 'auth/')) {
            self::flushCache();
        }

        return $result;
    }

    private function toApiResponse(Response $response): ApiResponse
    {
        $body = $response->json();

        if ($response->failed() || ! is_array($body) || ($body['success'] ?? true) === false) {
            throw $this->toException($response, is_array($body) ? $body : []);
        }

        return new ApiResponse(
            message: (string) ($body['message'] ?? ''),
            data: $body['data'] ?? null,
            meta: is_array($body['meta'] ?? null) ? $body['meta'] : null,
        );
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout($this->timeout);

        return $this->token ? $request->withToken($this->token) : $request;
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/api/v1/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function toException(Response $response, array $body): MeidacApiException
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];

        return new MeidacApiException(
            message: (string) ($body['message'] ?? 'Terjadi kesalahan pada server backend.'),
            status: $response->status(),
            errorCode: (string) ($error['code'] ?? 'UNKNOWN_ERROR'),
            details: is_array($error['details'] ?? null) ? $error['details'] : [],
        );
    }
}
