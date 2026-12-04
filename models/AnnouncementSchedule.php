<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

/**
 * When an announcement is live. Pure date rules: with no dates it is always live, with dates it is live from the start to
 * the end date, both days included (either may be left open).
 */
class AnnouncementSchedule
{
    public static function isLive(?string $start, ?string $end, string $today): bool
    {
        $started = $start === null || $today >= $start;
        $notEnded = $end === null || $today <= $end;

        return $started && $notEnded;
    }

    /** What an admin sees beside an announcement: Live, Scheduled or Ended */
    public static function label(?string $start, ?string $end, string $today): string
    {
        $live = self::isLive(start: $start, end: $end, today: $today);
        if ($live) return 'Live';

        $notStarted = $start !== null && $today < $start;

        return $notStarted ? 'Scheduled' : 'Ended';
    }
}
