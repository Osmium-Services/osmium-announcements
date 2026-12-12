<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

use Osmium\Core\Library\OsmiumPDO;

/**
 * What a theme calls to show the announcement. Only one ever shows: of those live today, the first in display order.
 *
 *     $announcement = (new \Osmium\Services\OsmiumAnnouncements\Models\Announcements($this->osmium->dataSource))->current();
 *
 * It has title, body (safe HTML, print as it is), buttonText, url and image (any may be null). image is for core's imagePath().
 *
 * When none is live, a signed-in admin gets the next scheduled one, with previewFrom set to its start date (the theme
 * should show a banner). previewFrom is null on a live announcement. Visitors never get a scheduled one.
 */
class Announcements
{
    public function __construct(private OsmiumPDO $database)
    {
    }

    /**
     * @return array{title: string, body: string, image: ?string, buttonText: ?string, url: ?string, previewFrom: ?string}|null
     */
    public function current(?string $today = null): ?array
    {
        AnnouncementAdminBar::noteShown(); // The staff bar offers "Edit announcements" on a page that asked for one

        $today ??= \date('Y-m-d');
        $rows = (new Announcement($this->database))->listEnabled();
        $row = AnnouncementSchedule::firstLive(rows: $rows, today: $today);

        if ($row !== null) return $this->present($row) + ['previewFrom' => null];

        $upcoming = self::isAdminSession() ? AnnouncementSchedule::nextUpcoming(rows: $rows, today: $today) : null;

        return $upcoming === null ? null : $this->present($upcoming) + ['previewFrom' => $upcoming['schedule_start']];
    }

    /**
     * A signed-in, unlocked admin may preview a scheduled announcement on the site.
     */
    private static function isAdminSession(): bool
    {
        if (\session_status() !== PHP_SESSION_ACTIVE) return false;

        $isSignedIn = !empty($_SESSION['admin_user_id']) && !empty($_SESSION['admin_login_time']);
        $isLocked = !empty($_SESSION['admin_locked']);

        return $isSignedIn && !$isLocked;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{title: string, body: string, image: ?string, buttonText: ?string, url: ?string}
     */
    private function present(array $row): array
    {
        return [
            'title' => (string) $row['title'],
            'body' => AnnouncementHtml::clean((string) $row['body']),
            'image' => AnnouncementImage::path($row['image_name'] ?? null),
            'buttonText' => $row['button_text'] ?: null,
            'url' => $this->url($row),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function url(array $row): ?string
    {
        if ($row['link_type'] === 'url') return $row['link_url'] ?: null;

        $isPageLink = $row['link_type'] === 'page' && $row['page_url'] !== null;
        if (!$isPageLink) return null;

        $path = \trim((string) $row['page_url'], '/');

        return $path === '' ? '/' : '/' . $path . '/';
    }
}
