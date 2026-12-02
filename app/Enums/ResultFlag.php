<?php

namespace App\Enums;

/**
 * Penanda hasil stasiun untuk usulan Fit to Work.
 */
enum ResultFlag: string
{
    case Normal = 'NORMAL';
    case Attention = 'ATTENTION';
    case Critical = 'CRITICAL';
}
