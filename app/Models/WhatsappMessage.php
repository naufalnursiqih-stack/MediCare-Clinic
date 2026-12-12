<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu pesan WhatsApp otomatis ke pasien beserta hasil pengirimannya.
 *
 * @property int $id
 * @property string|null $patient_visit_id
 * @property int|null $visit_station_id
 * @property string|null $phone
 * @property string $type
 * @property string $message
 * @property string $status
 * @property string|null $error
 */
class WhatsappMessage extends Model
{
    public const TYPE_CALL = 'CALL';

    public const TYPE_FOLLOW_UP = 'FOLLOW_UP';

    public const TYPE_REFERRAL = 'REFERRAL';

    public const TYPE_RESULT_READY = 'RESULT_READY';

    public const TYPE_FIT_REFERRAL = 'FIT_REFERRAL';

    public const STATUS_SENT = 'SENT';

    public const STATUS_FAILED = 'FAILED';

    /** Gateway belum dikonfigurasi atau pasien tanpa No. HP: pesan hanya dicatat. */
    public const STATUS_SKIPPED = 'SKIPPED';

    protected $fillable = ['patient_visit_id', 'visit_station_id', 'phone', 'type', 'message', 'status', 'error'];

    protected function casts(): array
    {
        return ['visit_station_id' => 'integer'];
    }
}
