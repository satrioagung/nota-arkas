<?php

namespace App\Support;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Carbon;

class Format
{
    /**
     * Format nominal angka ke format Rupiah (IDR).
     */
    public static function rupiah(int|float|string|null $amount, bool $withPrefix = true): string
    {
        $numeric = is_numeric($amount) ? (float) $amount : 0.0;
        $formatted = number_format($numeric, 0, ',', '.');

        return $withPrefix ? 'Rp '.$formatted : $formatted;
    }

    /**
     * Format tanggal ke format Indonesia (dd/mm/yyyy).
     */
    public static function tanggal(DateTimeInterface|string|null $date, string $fallback = '-'): string
    {
        if ($date === null || $date === '') {
            return $fallback;
        }

        $carbon = $date instanceof CarbonInterface
            ? $date
            : Carbon::parse($date);

        $timezone = function_exists('app') && app()->bound('config')
            ? config('app.timezone', 'Asia/Jakarta')
            : 'Asia/Jakarta';

        return $carbon->timezone($timezone)->format('d/m/Y');
    }

    /**
     * Konversi nominal angka ke kata-kata bahasa Indonesia (terbilang), mendukung desimal.
     */
    public static function terbilang(int|float|string|null $amount, bool $withCurrency = true): string
    {
        if ($amount === null || $amount === '' || ! is_numeric($amount)) {
            return $withCurrency ? 'nol rupiah' : 'nol';
        }

        $numeric = (float) $amount;
        $isNegative = $numeric < 0;
        $absValue = abs($numeric);

        $formatted = number_format($absValue, 2, '.', '');
        [$integerPartStr, $decimalPartStr] = explode('.', $formatted);
        $integerPart = (int) $integerPartStr;
        $decimalTrimmed = rtrim($decimalPartStr, '0');

        $integerWords = $integerPart === 0
            ? 'nol'
            : trim(self::convertTerbilang($integerPart));

        $result = $integerWords;

        if ($decimalTrimmed !== '') {
            $digitNames = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
            $decimalWords = [];

            foreach (str_split($decimalTrimmed) as $digit) {
                $decimalWords[] = $digitNames[(int) $digit];
            }

            $result .= ' koma '.implode(' ', $decimalWords);
        }

        if ($isNegative) {
            $result = 'minus '.$result;
        }

        $normalized = preg_replace('/\s+/', ' ', trim($result)) ?? trim($result);

        return $withCurrency ? $normalized.' rupiah' : $normalized;
    }

    private static function convertTerbilang(int $number): string
    {
        $units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($number < 12) {
            return $units[$number];
        }
        if ($number < 20) {
            return self::convertTerbilang($number - 10).' belas';
        }
        if ($number < 100) {
            return self::convertTerbilang((int) floor($number / 10)).' puluh '.self::convertTerbilang($number % 10);
        }
        if ($number < 200) {
            return 'seratus '.self::convertTerbilang($number - 100);
        }
        if ($number < 1000) {
            return self::convertTerbilang((int) floor($number / 100)).' ratus '.self::convertTerbilang($number % 100);
        }
        if ($number < 2000) {
            return 'seribu '.self::convertTerbilang($number - 1000);
        }
        if ($number < 1000000) {
            return self::convertTerbilang((int) floor($number / 1000)).' ribu '.self::convertTerbilang($number % 1000);
        }
        if ($number < 1000000000) {
            return self::convertTerbilang((int) floor($number / 1000000)).' juta '.self::convertTerbilang($number % 1000000);
        }
        if ($number < 1000000000000) {
            return self::convertTerbilang((int) floor($number / 1000000000)).' miliar '.self::convertTerbilang($number % 1000000000);
        }

        return self::convertTerbilang((int) floor($number / 1000000000000)).' triliun '.self::convertTerbilang($number % 1000000000000);
    }
}
