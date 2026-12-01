<?php

namespace App\Services\Meidac;

/**
 * Isi amplop respons sukses backend: `{ success, message, data, meta }`.
 */
final readonly class ApiResponse
{
    /**
     * @param  array{page?: int, limit?: int, total?: int, totalPages?: int}|null  $meta
     */
    public function __construct(
        public string $message,
        public mixed $data,
        public ?array $meta = null,
    ) {}

    /**
     * Data dalam bentuk array (kosong bila backend mengirim null / bukan array).
     *
     * @return array<mixed>
     */
    public function array(): array
    {
        return is_array($this->data) ? $this->data : [];
    }

    /**
     * Data daftar + meta pagination, siap dikirim sebagai props Inertia.
     *
     * @return array{items: array<mixed>, meta: array{page: int, limit: int, total: int, totalPages: int}}
     */
    public function paginated(): array
    {
        $items = $this->array();

        return [
            'items' => $items,
            'meta' => [
                'page' => (int) ($this->meta['page'] ?? 1),
                'limit' => (int) ($this->meta['limit'] ?? count($items)),
                'total' => (int) ($this->meta['total'] ?? count($items)),
                'totalPages' => (int) ($this->meta['totalPages'] ?? 1),
            ],
        ];
    }
}
