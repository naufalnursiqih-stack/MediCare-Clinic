<?php

namespace App\Enums;

/**
 * Cara pasien membayar langsung di kasir Front Office.
 */
enum PaymentMethod: string
{
    case Cash = 'CASH';
    case Debit = 'DEBIT';
    case Transfer = 'TRANSFER';
    case Qris = 'QRIS';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tunai',
            self::Debit => 'Kartu debit',
            self::Transfer => 'Transfer bank',
            self::Qris => 'QRIS',
        };
    }
}
