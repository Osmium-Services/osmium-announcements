<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

/**
 * What the announcements service tells the front-end staff bar: that the page asked for announcements (adminbar.context) and the
 * admin link that goes with it (adminbar.links). A theme asks through Announcements::active(), which notes it here; core
 * asks after the page is built, so the answer is current. A supporting link (order 90): it sits after the page's own and
 * any main service link. A page that did not ask for announcements announces nothing.
 */
class AnnouncementAdminBar
{
    private static bool $shown = false;

    /** Called by Announcements::active() */
    public static function noteShown(): void
    {
        self::$shown = true;
    }

    public static function wasShown(): bool
    {
        return self::$shown;
    }

    /** For tests: forget that announcements were asked for. */
    public static function forgetShown(): void
    {
        self::$shown = false;
    }

    /**
     * @param array<string, mixed> $payload the finished page's view data (unused: Announcements::active() notes itself)
     * @return string|null "announcements:all" when the page asked for announcements, null otherwise
     */
    public static function context(array $payload): ?string
    {
        return self::$shown ? 'announcements:all' : null;
    }

    /**
     * @param array{context?: string, role?: string} $payload
     * @return array<int, array<string, mixed>>|null
     */
    public static function links(array $payload): ?array
    {
        $isContext = ($payload['context'] ?? '') === 'announcements:all';
        if (!$isContext) return null;

        return [['label' => 'Edit announcements', 'icon' => 'bx-notification', 'path' => 'announcements/', 'primary' => true, 'order' => 90]];
    }
}
