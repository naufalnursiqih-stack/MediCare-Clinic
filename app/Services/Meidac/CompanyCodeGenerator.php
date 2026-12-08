<?php

namespace App\Services\Meidac;

/**
 * Kode perusahaan otomatis (mis. COMP-001 → COMP-002).
 */
class CompanyCodeGenerator extends CodeGenerator
{
    public const DEFAULT_PREFIX = 'COMP-';

    protected function endpoint(): string
    {
        return 'companies';
    }

    protected function defaultPrefix(): string
    {
        return self::DEFAULT_PREFIX;
    }
}
