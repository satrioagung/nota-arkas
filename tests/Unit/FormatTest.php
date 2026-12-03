<?php

namespace Tests\Unit;

use App\Support\Format;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public function test_formats_rupiah_correctly(): void
    {
        $this->assertSame('Rp 0', Format::rupiah(0));
        $this->assertSame('Rp 240.000', Format::rupiah(240000));
        $this->assertSame('1.500.000', Format::rupiah(1500000, false));
    }

    public function test_formats_indonesian_date_correctly(): void
    {
        $this->assertSame('-', Format::tanggal(null));
        $this->assertSame('17/03/2022', Format::tanggal('2022-03-17'));
    }

    public function test_formats_terbilang_correctly(): void
    {
        $this->assertSame('nol rupiah', Format::terbilang(0));
        $this->assertSame('delapan ratus lima puluh rupiah', Format::terbilang(850));
        $this->assertSame('seratus dua puluh lima ribu rupiah', Format::terbilang(125000));
        $this->assertSame('empat ratus ribu rupiah', Format::terbilang(400000));
        $this->assertSame('satu juta dua ratus lima puluh ribu rupiah', Format::terbilang(1250000));
        $this->assertSame('dua miliar lima ratus juta rupiah', Format::terbilang(2500000000));
        $this->assertSame('seratus dua puluh lima ribu koma lima rupiah', Format::terbilang(125000.5));
        $this->assertSame('seribu lima ratus koma dua lima rupiah', Format::terbilang(1500.25));
        $this->assertSame('seratus sebelas', Format::terbilang(111, false));
    }
}
