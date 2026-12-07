<?php

if (!function_exists('formatBytes')) {
    function formatBytes(int|float $bytes, $precision = 2)
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = floor(log($bytes, 1024));
        return round($bytes / (1024 ** $pow), $precision) . ' ' . $units[(int) $pow];
    }
}

if (!function_exists('formatValidity')) {
    function formatValidity(string $validity)
    {
        if (preg_match('/^(\d+)([dhms])$/', $validity, $matches)) {
            $value = (int) $matches[1];
            $unit = $matches[2];

            switch ($unit) {
                case 'd':
                    return "$value Hari";
                case 'h':
                    return "$value Jam";
                case 'm':
                    return "$value Menit";
                case 's':
                    return "$value Detik";
            }
        }

        return $validity;
    }
}

if (!function_exists('formatUptime')) {
    function formatUptime(int $seconds)
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $seconds = $seconds % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }
}

if (!function_exists('formatCurrency')) {
    function formatCurrency(float $amount, string $currency = 'IDR')
    {
        switch ($currency) {
            case 'IDR':
                return 'Rp ' . number_format($amount, 0, ',', '.');
            case 'USD':
                return '$' . number_format($amount, 2, '.', ',');
            default:
                return number_format($amount, 2);
        }
    }
}
