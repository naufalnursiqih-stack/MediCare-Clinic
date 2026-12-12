<?php

namespace Tests\Unit;

use App\Services\Mcu\UnitResultForms;
use PHPUnit\Framework\TestCase;

class LabCategoryTest extends TestCase
{
    public function test_lab_items_are_grouped_like_the_old_form(): void
    {
        $this->assertSame('Hematologi', UnitResultForms::labCategory('Hemoglobin'));
        $this->assertSame('Hematologi', UnitResultForms::labCategory('MCHC', 'Laboratorium'));
        $this->assertSame('Kimia', UnitResultForms::labCategory('Cholesterol LDL'));
        $this->assertSame('Kimia', UnitResultForms::labCategory('SGOT'));
        $this->assertSame('Urine', UnitResultForms::labCategory('Leukosit urin'));
        $this->assertSame('NAPZA', UnitResultForms::labCategory('THC'));
        $this->assertSame('Imunoserologi', UnitResultForms::labCategory('HBsAg'));
        // Kategori spesifik dari backend dipakai apa adanya.
        $this->assertSame('Hematologi Rutin', UnitResultForms::labCategory('Leukosit', 'Hematologi Rutin'));
        $this->assertSame('Lainnya', UnitResultForms::labCategory('Pemeriksaan X'));
    }
}
