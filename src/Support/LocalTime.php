<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Carbon;

/** Format waktu untuk tampilan server-side (cadangan; browser memperbaikinya ke zona waktu perangkat lewat JS). */
class LocalTime
{
    public static function tz(): string
    {
        try {
            $tz = AttendanceRecapService::timezone();
        } catch (\Throwable $e) {
            $tz = null;
        }

        $tz = $tz ?: config('app.timezone');

        return ($tz === 'UTC' || ! $tz) ? 'Asia/Jakarta' : $tz;
    }

    public static function fmt(?string $iso, string $format = 'H:i'): string
    {
        return $iso ? Carbon::parse($iso)->timezone(static::tz())->format($format) : '';
    }
}
