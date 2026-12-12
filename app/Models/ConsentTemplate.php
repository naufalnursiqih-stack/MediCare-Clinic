<?php

namespace App\Models;

use App\Enums\VisitPurpose;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Master Consent: satu versi dokumen persetujuan.
 *
 * Isi tidak pernah diubah langsung. Mengubah isi = membuat baris versi baru dengan `key` yang sama,
 * sehingga persetujuan pasien selalu merujuk teks yang benar-benar ia tandatangani.
 *
 * @property int $id
 * @property string $key
 * @property int $version
 * @property array<int, string> $purposes
 * @property array<int, int>|null $company_ids
 * @property bool $is_required
 * @property string $frequency EVERY_VISIT | YEARLY
 * @property int $sort_order
 * @property array<string, mixed> $content
 * @property string $status ACTIVE | INACTIVE
 * @property string|null $created_by
 * @property Carbon $created_at
 */
class ConsentTemplate extends Model
{
    public const EVERY_VISIT = 'EVERY_VISIT';

    public const YEARLY = 'YEARLY';

    public const FREQUENCIES = [self::EVERY_VISIT, self::YEARLY];

    /** Persetujuan tahunan berlaku sekian hari. */
    public const YEARLY_DAYS = 365;

    protected $fillable = ['key', 'version', 'purposes', 'company_ids', 'is_required', 'frequency', 'sort_order', 'content', 'status', 'created_by'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'purposes' => 'array',
            'company_ids' => 'array',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'content' => 'array',
        ];
    }

    /**
     * Versi terbaru setiap dokumen (aktif maupun tidak), untuk daftar Master Consent.
     *
     * @return Collection<int, self>
     */
    public static function latestVersions(): Collection
    {
        return self::query()
            ->whereIn('id', self::query()->selectRaw('MAX(id)')->groupBy('key'))
            ->orderBy('sort_order')
            ->orderBy('key')
            ->get();
    }

    /**
     * Dokumen yang berlaku untuk kunjungan: versi terbaru yang aktif, sesuai jenis kunjungan
     * dan perusahaan pasien (dokumen umum + dokumen khusus perusahaan tersebut).
     *
     * @return Collection<int, self>
     */
    public static function activeFor(VisitPurpose $purpose, ?int $companyId): Collection
    {
        return self::latestVersions()
            ->filter(fn (self $template) => $template->status === 'ACTIVE'
                && in_array($purpose->value, $template->purposes, true)
                && ($template->company_ids === null || $template->company_ids === [] || ($companyId !== null && in_array($companyId, $template->company_ids, true))))
            ->values();
    }

    /**
     * Versi terbaru satu dokumen.
     */
    public static function latest(string $key): ?self
    {
        return self::query()->where('key', $key)->orderByDesc('version')->first();
    }

    /**
     * Isi dokumen untuk halaman portal (bentuk sama dengan ConsentDocumentContent di frontend).
     *
     * @return array<string, mixed>
     */
    public function toDocument(): array
    {
        return [
            ...$this->content,
            'key' => $this->key,
            'templateId' => $this->id,
            'version' => $this->version,
            'required' => $this->is_required,
            'frequency' => $this->frequency,
        ];
    }
}
