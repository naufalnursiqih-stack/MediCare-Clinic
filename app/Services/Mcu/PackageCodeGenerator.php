<?php

namespace App\Services\Mcu;

use App\Services\Meidac\CodeGenerator;

/**
 * Kode paket MCU otomatis (mis. KMU-007 → KMU-008).
 */
class PackageCodeGenerator extends CodeGenerator
{
    public const DEFAULT_PREFIX = 'MCU-';

    protected function endpoint(): string
    {
        return 'mcu-packages';
    }

    protected function defaultPrefix(): string
    {
        return self::DEFAULT_PREFIX;
    }
}
