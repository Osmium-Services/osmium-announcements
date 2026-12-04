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
 */
class Announcements
{
    public function __construct(private OsmiumPDO $database)
    {
    }

    /**
     * @return array{title: string, body: string, image: ?string, buttonText: ?string, url: ?string}|null
     */
    public function current(?string $today = null): ?array
    {
        AnnouncementAdminBar::noteShown(); // The staff bar offers "Edit announcements" on a page that asked for one

        $today ??= \date('Y-m-d');
        $rows = (new Announcement($this->database))->listEnabled();
        $row = AnnouncementSchedule::firstLive(rows: $rows, today: $today);

        return $row === null ? null : $this->present($row);
    }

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

    private function url(array $row): ?string
    {
        if ($row['link_type'] === 'url') return $row['link_url'] ?: null;

        $isPageLink = $row['link_type'] === 'page' && $row['page_url'] !== null;
        if (!$isPageLink) return null;

        $path = \trim((string) $row['page_url'], '/');

        return $path === '' ? '/' : '/' . $path . '/';
    }
}
