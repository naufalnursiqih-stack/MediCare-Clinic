<?php

namespace App\Enums;

enum StationStatus: string
{
    case Waiting = 'WAITING';
    case InProgress = 'IN_PROGRESS';

    /** Nakes sudah mengunggah hasil; menunggu dibaca dokter. Pasien sudah boleh lanjut ke stasiun lain. */
    case AwaitingReading = 'AWAITING_READING';
    case Done = 'DONE';
}
