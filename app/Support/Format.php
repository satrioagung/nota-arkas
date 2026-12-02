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
}
