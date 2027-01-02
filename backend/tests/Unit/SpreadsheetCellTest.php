<?php

namespace Tests\Unit;

use App\Support\TextCleaner;
use PHPUnit\Framework\TestCase;

/** Un nom piégé ne devient jamais une formule dans Excel. */
class SpreadsheetCellTest extends TestCase
{
    public function test_une_formule_devient_un_simple_texte(): void
    {
        foreach (['=1+1', '+SUM(A1)', '-cmd', '@x', "\t=1"] as $trap) {
            $this->assertSame("'".$trap, TextCleaner::cell($trap));
        }
        foreach (['Gants', '-2,5', '+237 699 00 00 00', '12 %', '', null, 5] as $normal) {
            $this->assertSame($normal, TextCleaner::cell($normal));
        }
    }
}
