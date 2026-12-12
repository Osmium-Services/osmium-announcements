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

    /**
     * The one announcement that shows: the first live one of rows already in display order
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>|null
     */
    public static function firstLive(array $rows, string $today): ?array
    {
        foreach ($rows as $row) {
            $live = self::isLive(start: $row['schedule_start'], end: $row['schedule_end'], today: $today);
            if ($live) return $row;
        }

        return null;
    }

    /**
     * The one not yet started that starts soonest (display order settles a tie), of rows already in display order
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>|null
     */
    public static function nextUpcoming(array $rows, string $today): ?array
    {
        $next = null;
        foreach ($rows as $row) {
            $start = $row['schedule_start'];
            $isUpcoming = $start !== null && $today < $start;
            $isSooner = $isUpcoming && ($next === null || $start < $next['schedule_start']);
            if ($isSooner) $next = $row;
        }

        return $next;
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
