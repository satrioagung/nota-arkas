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
     * Konversi nominal angka ke kata-kata bahasa Indonesia (terbilang).
     */
    public static function terbilang(int|float|string|null $amount, bool $withCurrency = true): string
    {
        $number = (int) round(is_numeric($amount) ? abs((float) $amount) : 0);

        if ($number === 0) {
            return $withCurrency ? 'nol rupiah' : 'nol';
        }

        $words = trim(self::convertTerbilang($number));
        $normalized = preg_replace('/\s+/', ' ', $words) ?? $words;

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
