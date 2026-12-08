<?php

namespace App\Models;

use App\Enums\PriceChangeType;
use Database\Factories\PriceChangeLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu baris riwayat perubahan harga/tarif.
 *
 * @property int $id
 * @property PriceChangeType $type
 * @property string $subject contoh: "KMU01 · KMU01 CAV MALE" atau "PT.A · KMU01 CAV MALE"
 * @property int|null $mcu_package_id
 * @property int|null $company_id
 * @property string|null $old_price null bila sebelumnya belum ada harga
 * @property string|null $new_price null bila harga dihapus/dinonaktifkan
 * @property string|null $reason
 * @property string|null $changed_by
 * @property string|null $changed_by_role
 * @property Carbon $created_at
 */
class PriceChangeLog extends Model
{
    /** @use HasFactory<PriceChangeLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'type', 'subject', 'mcu_package_id', 'company_id', 'old_price', 'new_price', 'reason', 'changed_by', 'changed_by_role',
    ];

    protected function casts(): array
    {
        return [
            'type' => PriceChangeType::class,
            'mcu_package_id' => 'integer',
            'company_id' => 'integer',
            'old_price' => 'decimal:2',
            'new_price' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return array{id: int, type: string, typeLabel: string, subject: string, oldPrice: float|null, newPrice: float|null, reason: string|null, changedBy: string|null, changedByRole: string|null, changedAt: string}
     */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'typeLabel' => $this->type->label(),
            'subject' => $this->subject,
            'oldPrice' => $this->old_price !== null ? (float) $this->old_price : null,
            'newPrice' => $this->new_price !== null ? (float) $this->new_price : null,
            'reason' => $this->reason,
            'changedBy' => $this->changed_by,
            'changedByRole' => $this->changed_by_role,
            'changedAt' => $this->created_at->toIso8601String(),
        ];
    }
}
