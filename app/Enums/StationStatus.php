<?php

namespace App\Enums;

enum StationStatus: string
{
    case Waiting = 'WAITING';
    case InProgress = 'IN_PROGRESS';
    case Done = 'DONE';
}
