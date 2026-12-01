<?php

namespace App\Services\Meidac;

use RuntimeException;

/**
 * Error dari backend MEIDAC: `{ success: false, message, error: { code, details } }`.
 *
 * Status 0 berarti backend tidak dapat dihubungi (timeout / jaringan).
 */
class MeidacApiException extends RuntimeException
{
    /**
     * @param  array<int, array{field?: string, messages?: array<int, string>}>  $details
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode = 'UNKNOWN_ERROR',
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function unreachable(): self
    {
        return new self(
            'Tidak dapat menghubungi server backend MEIDAC. Silakan coba beberapa saat lagi.',
            0,
            'BACKEND_UNREACHABLE',
        );
    }

    public function isUnauthorized(): bool
    {
        return $this->status === 401;
    }

    /**
     * Pesan error per field, contoh: `['nik' => 'NIK sudah terdaftar.']`.
     *
     * @param  array<string, string>  $fieldMap  ganti nama field backend → nama field form.
     * @return array<string, string>
     */
    public function fieldErrors(array $fieldMap = []): array
    {
        $errors = [];

        foreach ($this->details as $detail) {
            $field = $detail['field'] ?? null;
            $message = $detail['messages'][0] ?? $detail['message'] ?? null;

            if (! is_string($field) || ! is_string($message)) {
                continue;
            }

            $field = $fieldMap[$field] ?? $field;
            $errors[$field] ??= $message;
        }

        return $errors;
    }
}
