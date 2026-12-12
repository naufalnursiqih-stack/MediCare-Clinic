<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Support\DocumentCounter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Corporate invoice: tagihan massal ke perusahaan.
 *
 * @property int $id
 * @property string $number
 * @property int $company_id
 * @property string $company_name
 * @property string $period YYYY-MM
 * @property array<int, array{description: string, quantity: int, price: float}> $lines
 * @property int $participants_count
 * @property string $total
 * @property InvoiceStatus $status
 * @property Carbon $issued_at
 * @property Carbon $due_at
 * @property Carbon|null $paid_at
 * @property string|null $issued_by
 */
class CompanyInvoice extends Model
{
    protected $fillable = [
        'number', 'company_id', 'company_name', 'period', 'lines', 'participants_count', 'total', 'status',
        'issued_at', 'due_at', 'paid_at', 'issued_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'lines' => 'array',
            'total' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'issued_at' => 'date:Y-m-d',
            'due_at' => 'date:Y-m-d',
            'paid_at' => 'date:Y-m-d',
        ];
    }

    /**
     * @return HasMany<PatientVisit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(PatientVisit::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === InvoiceStatus::Issued && $this->due_at->isPast();
    }

    /**
     * Nomor invoice berikutnya, contoh: INV/KMU/2026/12/0001. Urutan berlanjut sepanjang tahun (reset tahunan).
     */
    public static function nextNumber(): string
    {
        $yearPrefix = 'INV/KMU/'.now()->format('Y').'/';
        $sequence = DocumentCounter::next(
            'invoice:'.now()->format('Y'),
            fn () => DocumentCounter::maxSequence(self::query()->where('number', 'like', $yearPrefix.'%')->pluck('number'), $yearPrefix),
        );

        return $yearPrefix.now()->format('m').'/'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
