<?php

namespace App\Services\Meidac;

/**
 * Membaca token dan profil dari respons login backend.
 *
 * Dokumentasi OpenAPI hanya menyebut "token Bearer + ringkasan profil" tanpa
 * contoh JSON, jadi beberapa nama key umum diperiksa secara berurutan.
 */
final readonly class LoginResult
{
    /**
     * @param  array<string, mixed>  $user
     */
    public function __construct(
        public string $token,
        public array $user,
    ) {}

    /**
     * @param  array<int, string>  $userKeys  key profil yang dicari, contoh: ['user'] atau ['patient', 'account'].
     */
    public static function fromResponse(ApiResponse $response, array $userKeys): self
    {
        $data = $response->array();

        $token = $data['token']
            ?? $data['accessToken']
            ?? $data['access_token']
            ?? ($data['auth']['token'] ?? null);

        if (! is_string($token) || $token === '') {
            throw new MeidacApiException('Respons login dari backend tidak berisi token.', 502, 'INVALID_LOGIN_RESPONSE');
        }

        $user = [];

        foreach ($userKeys as $key) {
            if (is_array($data[$key] ?? null)) {
                $user = [...$data[$key], ...$user];
            }
        }

        if ($user === []) {
            $user = collect($data)->except(['token', 'accessToken', 'access_token', 'tokenType', 'expiresAt'])->all();
        }

        return new self($token, $user);
    }
}
