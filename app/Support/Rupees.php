<?php

namespace App\Support;

/** Money the way it is written in India: ₹1,23,456 and short forms for charts (₹1.2 L). */
class Rupees
{
    public static function full(float|int|string|null $amount, int $decimals = 0): string
    {
        $amount = round((float) $amount, $decimals);
        [$whole, $part] = array_pad(explode('.', number_format(abs($amount), $decimals, '.', '')), 2, '');
        $last = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $whole = $rest === '' ? $last : preg_replace('/\B(?=(\d{2})+$)/', ',', $rest) . ',' . $last;

        return ($amount < 0 ? '-' : '') . '₹' . $whole . ($part !== '' ? '.' . $part : '');
    }

    public static function short(float|int $amount): string
    {
        return match (true) {
            $amount >= 10000000 => '₹' . round($amount / 10000000, 1) . ' Cr',
            $amount >= 100000 => '₹' . round($amount / 100000, 1) . ' L',
            $amount >= 10000 => '₹' . round($amount / 1000, 1) . 'K',
            default => self::full($amount),
        };
    }

    /** A round number at or above the highest bar, so chart lines land on clean values. */
    public static function ceiling(float $highest): float
    {
        if ($highest <= 0) {
            return 100;
        }
        $step = 10 ** floor(log10($highest));
        foreach ([1, 2, 4, 5, 6, 8, 10] as $times) {
            if ($highest <= $step * $times) {
                return $step * $times;
            }
        }

        return $step * 10;
    }
}
