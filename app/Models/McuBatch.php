<?php

namespace App\Models;

use App\Enums\McuType;
use App\Support\DocumentCounter;
use Database\Factories\McuBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Rombongan MCU (pendaftaran kolektif dari satu perusahaan).
 *
 * @property int $id
 * @property string $code
 * @property int $company_id
 * @property string $company_name
 * @property Carbon $scheduled_date
 * @property McuType $mcu_type
 * @property string|null $pic
 * @property string|null $note
 * @property string|null $created_by
 */
class McuBatch extends Model
{
    /** @use HasFactory<McuBatchFactory> */
    use HasFactory;

    protected $fillable = ['code', 'company_id', 'company_name', 'scheduled_date', 'mcu_type', 'pic', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'scheduled_date' => 'date:Y-m-d',
            'mcu_type' => McuType::class,
        ];
    }

    /**
     * @return HasMany<McuBatchParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(McuBatchParticipant::class)->orderBy('full_name');
    }

    /**
     * Status dihitung dari tanggal & kehadiran: Dijadwalkan → Berlangsung → Selesai.
     */
    public function status(int $total, int $arrived): string
    {
        return match (true) {
            $this->scheduled_date->isFuture() && $arrived === 0 => 'Dijadwalkan',
            $this->scheduled_date->isPast() && ! $this->scheduled_date->isToday(), $total > 0 && $arrived >= $total => 'Selesai',
            default => 'Berlangsung',
        };
    }

    /**
     * Kode rombongan berikutnya, contoh: RB-2612-01.
     */
    public static function nextCode(Carbon $date): string
    {
        $prefix = 'RB-'.$date->format('ym').'-';
        $sequence = DocumentCounter::next(
            'batch:'.$date->format('ym'),
            fn () => DocumentCounter::maxSequence(self::query()->where('code', 'like', $prefix.'%')->pluck('code'), $prefix),
        );

        return $prefix.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
    }
}
