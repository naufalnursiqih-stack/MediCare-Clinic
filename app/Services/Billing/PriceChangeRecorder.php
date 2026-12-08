<?php

namespace App\Services\Billing;

use App\Enums\PriceChangeType;
use App\Models\PriceChangeLog;
use App\Support\ApiSession;
use App\Support\StaffAccess;

/**
 * Mencatat perubahan harga ke Riwayat Perubahan Harga beserta nama & role petugas yang mengubah.
 * Tidak mencatat apa pun bila harganya sebenarnya tidak berubah.
 */
class PriceChangeRecorder
{
    public function __construct(private readonly ApiSession $session) {}

    public function record(
        PriceChangeType $type,
        string $subject,
        float|int|string|null $oldPrice,
        float|int|string|null $newPrice,
        ?string $reason = null,
        ?int $packageId = null,
        ?int $companyId = null,
    ): ?PriceChangeLog {
        $old = $oldPrice === null || $oldPrice === '' ? null : round((float) $oldPrice, 2);
        $new = $newPrice === null || $newPrice === '' ? null : round((float) $newPrice, 2);

        if ($old === $new) {
            return null;
        }

        return PriceChangeLog::create([
            'type' => $type,
            'subject' => $subject,
            'mcu_package_id' => $packageId,
            'company_id' => $companyId,
            'old_price' => $old,
            'new_price' => $new,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'changed_by' => $this->session->name('cms'),
            'changed_by_role' => app(StaffAccess::class)->role()?->label(),
        ]);
    }
}
