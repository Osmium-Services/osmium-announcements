<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

use Osmium\Core\Library\OsmiumPDO;

/**
 * What a theme calls to show the announcements: the ones live today, in display order.
 *
 *     $announcements = (new \Osmium\Services\OsmiumAnnouncements\Models\Announcements($this->osmium->dataSource))->active();
 *
 * Each has title, body (safe HTML, print as it is), buttonText and url (either may be null).
 */
class Announcements
{
    public function __construct(private OsmiumPDO $database)
    {
    }

    /**
     * @return list<array{title: string, body: string, buttonText: ?string, url: ?string}>
     */
    public function active(?string $today = null): array
    {
        AnnouncementAdminBar::noteShown(); // The staff bar offers "Edit announcements" on a page that asked for them

        $today ??= \date('Y-m-d');
        $rows = (new Announcement($this->database))->listEnabled();
        $live = \array_filter($rows, static fn(array $row): bool => AnnouncementSchedule::isLive(
            start: $row['schedule_start'],
            end: $row['schedule_end'],
            today: $today,
        ));

        return \array_values(\array_map($this->present(...), $live));
    }

    private function present(array $row): array
    {
        return [
            'title' => (string) $row['title'],
            'body' => AnnouncementHtml::clean((string) $row['body']),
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
