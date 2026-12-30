<?php

namespace App\Services\Ai;

use Carbon\Carbon;

/** Indian number and date formats. */
class Fmt
{
    public static function num($n, int $decimals = 0): string
    {
        if ($n === null || $n === '') {
            return '–';
        }
        $n = round((float) $n, $decimals);
        $sign = $n < 0 ? '-' : '';
        [$whole, $part] = array_pad(explode('.', number_format(abs($n), $decimals, '.', '')), 2, '');
        if (strlen($whole) > 3) {
            $whole = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($whole, 0, -3)).','.substr($whole, -3);
        }

        return $sign.$whole.($part !== '' ? ".$part" : '');
    }

    public static function money($n): string
    {
        if ($n === null) {
            return '–';
        }
        $a = abs((float) $n);

        return match (true) {
            $a >= 1e7 => '₹'.self::num($n / 1e7, 2).' Cr',
            $a >= 1e5 => '₹'.self::num($n / 1e5, 2).' L',
            default => '₹'.self::num($n),
        };
    }

    public static function pct($n, bool $sign = false, int $decimals = 0): string
    {
        if ($n === null) {
            return '–';
        }
        $v = number_format($n * 100, $decimals);

        return ($sign && $n > 0 ? '+' : '').$v.'%';
    }

    public static function month(?string $key): string
    {
        return $key ? Carbon::createFromFormat('!Y-m', $key)->format('M Y') : '–';
    }

    public static function date(?string $d): string
    {
        return $d ? Carbon::parse($d)->format('d M Y') : '–';
    }
}
