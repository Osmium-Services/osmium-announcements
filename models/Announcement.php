<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

use Osmium\Core\Library\OsmiumPDO;
use Osmium\Core\Models\Model;

/**
 * The announcements an admin manages. An announcement is soft-deleted first and only removed for good from the bin.
 */
class Announcement extends Model
{
    protected ?string $sqlDir = __DIR__ . '/sql';

    public function __construct(OsmiumPDO $database)
    {
        parent::__construct(database: $database, tableName: 'announcements');
    }

    /**
     * Every live (not binned) announcement in display order, with the linked page's url
     *
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        return $this->rows('announcement-list-all.sql');
    }

    /**
     * Enabled announcements in display order: the public list before the schedule is applied
     *
     * @return list<array<string, mixed>>
     */
    public function listEnabled(): array
    {
        return $this->rows('announcement-list-enabled.sql');
    }

    /**
     * Pages an announcement can link to: id, url, title
     *
     * @return list<array<string, mixed>>
     */
    public function listPages(): array
    {
        return $this->rows('announcement-list-pages.sql');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecent(): array
    {
        return $this->rows('announcement-list-recent.sql');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDeleted(): array
    {
        return $this->rows('announcement-list-deleted.sql');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(int $id): ?array
    {
        return $this->one(file: 'announcement-get-by-id.sql', id: $id);
    }

    /**
     * Like getById() but also finds binned announcements, for restore and permanent delete
     *
     * @return array<string, mixed>|null
     */
    public function getAnyById(int $id): ?array
    {
        return $this->one(file: 'announcement-get-any.sql', id: $id);
    }

    /**
     * @param array{title: string, body: string, buttonText: ?string, linkType: string, linkPageId: ?int, linkUrl: ?string, enabled: bool, sortOrder: int, scheduleStart: ?string, scheduleEnd: ?string} $details
     */
    public function create(array $details): int
    {
        $this->database->query($this->loadSqlFile('announcement-create.sql'));
        $this->bindDetails($details);
        $this->database->execute();

        return (int) $this->database->lastInsertId();
    }

    /**
     * @param array{title: string, body: string, buttonText: ?string, linkType: string, linkPageId: ?int, linkUrl: ?string, enabled: bool, sortOrder: int, scheduleStart: ?string, scheduleEnd: ?string} $details
     */
    public function update(int $id, array $details): void
    {
        $this->database->query($this->loadSqlFile('announcement-update.sql'));
        $this->database->bind(param: ':id', value: $id);
        $this->bindDetails($details);
        $this->database->execute();
    }

    public function setImage(int $id, ?string $imageName): void
    {
        $this->database->query($this->loadSqlFile('announcement-set-image.sql'));
        $this->database->bind(param: ':id', value: $id);
        $this->database->bind(param: ':image_name', value: $imageName);
        $this->database->execute();
    }

    public function setEnabled(int $id, bool $enabled): void
    {
        $this->database->query($this->loadSqlFile('announcement-set-enabled.sql'));
        $this->database->bind(param: ':id', value: $id);
        $this->database->bind(param: ':enabled', value: $enabled ? 1 : 0);
        $this->database->execute();
    }

    public function softDelete(int $id): void
    {
        $this->run(file: 'announcement-soft-delete.sql', id: $id);
    }

    public function restore(int $id): void
    {
        $this->run(file: 'announcement-restore.sql', id: $id);
    }

    public function hardDelete(int $id): void
    {
        $this->run(file: 'announcement-hard-delete.sql', id: $id);
    }

    /** @return int How many announcements were removed */
    public function purgeDeleted(): int
    {
        $this->database->query($this->loadSqlFile('announcement-purge-deleted.sql'));
        $this->database->execute();

        return $this->database->rowCount();
    }

    /**
     * @param array<string, mixed> $details
     */
    private function bindDetails(array $details): void
    {
        $this->database->bind(param: ':title', value: $details['title']);
        $this->database->bind(param: ':body', value: $details['body']);
        $this->database->bind(param: ':button_text', value: $details['buttonText']);
        $this->database->bind(param: ':link_type', value: $details['linkType']);
        $this->database->bind(param: ':link_page_id', value: $details['linkPageId']);
        $this->database->bind(param: ':link_url', value: $details['linkUrl']);
        $this->database->bind(param: ':enabled', value: $details['enabled'] ? 1 : 0);
        $this->database->bind(param: ':sort_order', value: $details['sortOrder']);
        $this->database->bind(param: ':schedule_start', value: $details['scheduleStart']);
        $this->database->bind(param: ':schedule_end', value: $details['scheduleEnd']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $file): array
    {
        $this->database->query($this->loadSqlFile($file));

        return $this->database->resultset();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function one(string $file, int $id): ?array
    {
        $this->database->query($this->loadSqlFile($file));
        $this->database->bind(param: ':id', value: $id);
        $result = $this->database->single();

        return $result ?: null;
    }

    private function run(string $file, int $id): void
    {
        $this->database->query($this->loadSqlFile($file));
        $this->database->bind(param: ':id', value: $id);
        $this->database->execute();
    }
}
