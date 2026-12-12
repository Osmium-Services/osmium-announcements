<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Controllers;

use Osmium\Core\Library\OsmiumPDO;
use Osmium\Modules\Admin\Core\AdminController;
use Osmium\Modules\Admin\Services\OsmiumAdmin;
use Osmium\Services\OsmiumAnnouncements\Models\Announcement;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementHtml;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementImage;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementSchedule;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementText;

/**
 * Announcements controller - manages the announcements a theme shows.
 *
 * Routes:
 *   - index()  → /admin/announcements/
 *   - action() → /admin/announcements/action/   (AJAX CRUD; multipart when a picture is sent)
 */
class AnnouncementsController extends AdminController
{
    private const RECORD_TYPE = 'announcement';

    // =========================================================================
    // Public Actions
    // =========================================================================

    public function index(): void
    {
        $model = new Announcement($this->database());
        $today = \date('Y-m-d');

        $this->data['admin']['isAdmin'] = $this->isAdmin();
        $this->data['admin']['lists'] = require __DIR__ . '/../lists/announcements.php';
        $this->data['admin']['activeEditors'] = $this->activeEditors(self::RECORD_TYPE);
        $showing = AnnouncementSchedule::firstLive(rows: $model->listEnabled(), today: $today);
        $showingId = (int) ($showing['id'] ?? 0);
        $this->data['admin']['announcements'] = \array_map(fn(array $row): array => $this->formatItem(row: $row, today: $today, showingId: $showingId), $model->listAll());
        $this->data['admin']['recentAnnouncements'] = \array_map($this->formatRecentItem(...), $model->listRecent());
        $this->data['admin']['deletedAnnouncements'] = \array_map($this->formatDeletedItem(...), $model->listDeleted());

        $this->setView('announcements/index.phtml');
    }

    public function add(): void
    {
        $this->osmium->clearStashedQuerystring();
        $this->prepareFormData(model: new Announcement($this->database()), item: null);
        $this->setView('announcements/add.phtml');
    }

    public function edit(): void
    {
        $model = new Announcement($this->database());

        $id = (int) $this->osmium->getStashedParam(key: 'id', default: 0); // Core moves query params out of $_GET
        $this->osmium->clearStashedQuerystring();
        $row = $id ? $model->getById($id) : null;
        if (!$row) {
            $this->redirect('announcements/');

            return;
        }

        $this->openRecord(recordType: self::RECORD_TYPE, recordId: $id);
        $this->prepareFormData(model: $model, item: $this->formatItem(row: $row, today: \date('Y-m-d'), showingId: 0));
        $this->setView('announcements/edit.phtml');
    }

    public function action(): void
    {
        \header('Content-Type: application/json');

        $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
        if (!$isPost) $this->admin->jsonError('Method not allowed');

        $input = $this->admin->auth->getJsonInput();
        $action = $input['action'] ?? '';
        $id = (int) ($input['id'] ?? 0);

        $this->handlePresence(action: $action, input: $input, recordType: self::RECORD_TYPE);

        $csrfValid = $this->admin->auth->validateCsrfJson($input);
        if (!$csrfValid) $this->admin->jsonError('Invalid request token. Please refresh and try again.');

        $needsId = !\in_array($action, ['create', 'purge_deleted'], true);
        $missingParams = !$action || ($needsId && !$id);
        if ($missingParams) $this->admin->jsonError('Missing parameters');

        try {
            $result = match ($action) {
                'create' => $this->createItem($input),
                'update' => $this->updateItem(id: $id, input: $input),
                'enable' => $this->setEnabled(id: $id, enabled: true),
                'disable' => $this->setEnabled(id: $id, enabled: false),
                'delete' => $this->deleteItem($id),
                'restore' => $this->restoreItem($id),
                'permanently_delete' => $this->permanentlyDelete($id),
                'purge_deleted' => $this->purgeDeleted(),
                default => throw new \InvalidArgumentException('Unknown action'),
            };

            $this->admin->jsonSuccess($result);
        } catch (\Exception $e) {
            $this->admin->jsonError($e->getMessage());
        }
    }

    // =========================================================================
    // Private Helpers
    // =========================================================================

    /** @param array<string, mixed>|null $item a formatted announcement, or null for a new one */
    private function prepareFormData(Announcement $model, ?array $item): void
    {
        $this->data['admin']['announcement'] = $item ?? [
            'id' => 0, 'title' => '', 'body' => '', 'buttonText' => '', 'linkType' => 'none', 'linkPageId' => '',
            'linkUrl' => '', 'enabled' => true, 'sortOrder' => 0, 'scheduleStart' => '', 'scheduleEnd' => '', 'imageUrl' => '',
        ];
        $this->data['admin']['pages'] = $model->listPages();
        $this->data['admin']['showSavedMessage'] = $this->consumeSavedFlag();
    }

    private function consumeSavedFlag(): bool
    {
        $wasSaved = isset($_SESSION['announcement_saved']);
        unset($_SESSION['announcement_saved']);

        return $wasSaved;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function createItem(array $input): array
    {
        $details = $this->validateDetails($input);
        $upload = $this->validateUpload();
        $model = new Announcement($this->database());

        $imageName = $upload === null ? null : $this->savePicture(upload: $upload, title: $details['title']);
        $newId = $model->create($details);
        $model->setImage(id: $newId, imageName: $imageName);

        $this->logChange(action: 'Created', id: $newId, name: $details['title']);
        $_SESSION['announcement_saved'] = true;

        return ['success' => true, 'id' => $newId];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function updateItem(int $id, array $input): array
    {
        $details = $this->validateDetails($input);
        $upload = $this->validateUpload();
        $model = new Announcement($this->database());

        $existing = $model->getById($id);
        if (!$existing) throw new \InvalidArgumentException('Announcement not found');

        $model->update(id: $id, details: $details);
        $this->changePicture(existing: $existing, upload: $upload, input: $input, title: $details['title'], model: $model);

        $this->logChange(action: 'Updated', id: $id, name: $details['title']);
        $_SESSION['announcement_saved'] = true;

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function setEnabled(int $id, bool $enabled): array
    {
        $model = new Announcement($this->database());
        $item = $model->getById($id);
        if (!$item) throw new \InvalidArgumentException('Announcement not found');

        $model->setEnabled(id: $id, enabled: $enabled);
        $this->logChange(action: $enabled ? 'Enabled' : 'Disabled', id: $id, name: $item['title']);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function deleteItem(int $id): array
    {
        $model = new Announcement($this->database());
        $item = $model->getById($id);
        if (!$item) throw new \InvalidArgumentException('Announcement not found');

        $model->softDelete($id);
        $this->logChange(action: 'Deleted', id: $id, name: $item['title']);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function restoreItem(int $id): array
    {
        $model = new Announcement($this->database());
        $item = $model->getAnyById($id);
        if (!$item) throw new \InvalidArgumentException('Announcement not found');

        $model->restore($id);
        $this->logChange(action: 'Restored', id: $id, name: $item['title']);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function permanentlyDelete(int $id): array
    {
        $notAdmin = !$this->isAdmin();
        if ($notAdmin) throw new \Exception('Unauthorized');

        $model = new Announcement($this->database());
        $item = $model->getAnyById($id);
        if (!$item) throw new \InvalidArgumentException('Announcement not found');

        $this->logChange(action: 'Permanently deleted', id: $id, name: $item['title']);
        AnnouncementImage::remove(name: $item['image_name'], root: $this->root());
        $model->hardDelete($id);

        return ['success' => true, 'id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function purgeDeleted(): array
    {
        $notAdmin = !$this->isAdmin();
        if ($notAdmin) throw new \Exception('Unauthorized');

        $model = new Announcement($this->database());
        foreach ($model->listDeleted() as $item) {
            AnnouncementImage::remove(name: $item['image_name'], root: $this->root());
        }

        $count = $model->purgeDeleted();
        $this->admin->model->changelog->log(description: "Purged {$count} deleted announcement(s)", recordType: self::RECORD_TYPE, recordId: 0);

        return ['success' => true, 'count' => $count];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{title: string, body: string, buttonText: ?string, linkType: string, linkPageId: ?int, linkUrl: ?string, enabled: bool, sortOrder: int, scheduleStart: ?string, scheduleEnd: ?string}
     */
    private function validateDetails(array $input): array
    {
        $title = \trim((string) ($input['title'] ?? ''));
        $titleMissing = $title === '';
        if ($titleMissing) throw new \InvalidArgumentException('Title is required');

        $body = AnnouncementHtml::clean((string) ($input['body'] ?? ''));
        $bodyMissing = $body === '';
        if ($bodyMissing) throw new \InvalidArgumentException('Text is required');

        $buttonText = AnnouncementText::nullIfEmpty((string) ($input['button_text'] ?? ''));
        $tooLong = \mb_strlen($title) > 150 || \mb_strlen((string) $buttonText) > 50;
        if ($tooLong) throw new \InvalidArgumentException('Title is limited to 150 characters and the button to 50');

        $link = $this->validateLink($input);
        $dates = $this->validateDates($input);

        return [
            'title' => $title,
            'body' => $body,
            'buttonText' => $buttonText,
            'linkType' => $link['type'],
            'linkPageId' => $link['pageId'],
            'linkUrl' => $link['url'],
            'enabled' => !empty($input['enabled']),
            'sortOrder' => \max(0, (int) ($input['sort_order'] ?? 0)),
            'scheduleStart' => $dates['start'],
            'scheduleEnd' => $dates['end'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{type: string, pageId: ?int, url: ?string}
     */
    private function validateLink(array $input): array
    {
        $type = (string) ($input['link_type'] ?? 'none');
        $typeUnknown = !\in_array($type, ['none', 'page', 'url'], true);
        if ($typeUnknown) throw new \InvalidArgumentException('Unknown link type');

        if ($type === 'page') {
            $pageId = (int) ($input['link_page_id'] ?? 0);
            $pageIds = \array_map('intval', \array_column((new Announcement($this->database()))->listPages(), 'id'));
            $pageMissing = !\in_array($pageId, $pageIds, true);
            if ($pageMissing) throw new \InvalidArgumentException('Choose a page to link to');

            return ['type' => 'page', 'pageId' => $pageId, 'url' => null];
        }

        if ($type === 'url') {
            $url = \trim((string) ($input['link_url'] ?? ''));
            $urlInvalid = !AnnouncementText::isValidLink($url);
            if ($urlInvalid) throw new \InvalidArgumentException('The link must be a web address starting http:// or https://, or a path on this site starting with /');

            return ['type' => 'url', 'pageId' => null, 'url' => $url];
        }

        return ['type' => 'none', 'pageId' => null, 'url' => null];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{start: ?string, end: ?string}
     */
    private function validateDates(array $input): array
    {
        $start = AnnouncementText::nullIfEmpty((string) ($input['schedule_start'] ?? ''));
        $end = AnnouncementText::nullIfEmpty((string) ($input['schedule_end'] ?? ''));

        $startBad = $start !== null && !AnnouncementText::isDate($start);
        $endBad = $end !== null && !AnnouncementText::isDate($end);
        if ($startBad || $endBad) throw new \InvalidArgumentException('Dates must be real dates');

        $endsBeforeStart = $start !== null && $end !== null && $end < $start;
        if ($endsBeforeStart) throw new \InvalidArgumentException('The end date cannot be before the start date');

        return ['start' => $start, 'end' => $end];
    }

    /**
     * A new picture replaces the saved one; "remove_image" takes it away; otherwise it stays
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $input
     * @param array{tmp_name: string, name: string}|null $upload
     */
    private function changePicture(array $existing, ?array $upload, array $input, string $title, Announcement $model): void
    {
        $removes = !empty($input['remove_image']);
        $keeps = $upload === null && !$removes;
        if ($keeps) return;

        $imageName = $upload === null ? null : $this->savePicture(upload: $upload, title: $title);
        $model->setImage(id: (int) $existing['id'], imageName: $imageName);
        AnnouncementImage::remove(name: $existing['image_name'], root: $this->root());
    }

    /**
     * The uploaded picture checked and ready to save, or null when none was sent
     *
     * @return array{tmp_name: string, name: string}|null
     */
    private function validateUpload(): ?array
    {
        $file = $_FILES['image'] ?? null;
        $noFileSent = $file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE;
        if ($noFileSent) return null;

        $uploadFailed = $file['error'] !== UPLOAD_ERR_OK;
        if ($uploadFailed) throw new \InvalidArgumentException('The picture did not upload');

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $typeNotAllowed = !\in_array($mimeType, AnnouncementImage::TYPES, true);
        if ($typeNotAllowed) throw new \InvalidArgumentException('The picture must be a JPG, PNG or WebP file');

        $maxUpload = OsmiumAdmin::getMaxUploadSize();
        $tooLarge = $file['size'] > $maxUpload['bytes'];
        if ($tooLarge) throw new \InvalidArgumentException('The picture is too large. Maximum ' . $maxUpload['formatted']);

        return ['tmp_name' => $file['tmp_name'], 'name' => (string) ($file['name'] ?? '')];
    }

    /** @param array{tmp_name: string, name: string} $upload */
    private function savePicture(array $upload, string $title): string
    {
        return AnnouncementImage::save(
            sourcePath: $upload['tmp_name'],
            title: $title,
            originalName: $upload['name'],
            root: $this->root(),
        );
    }

    private function root(): string
    {
        return (string) $_SERVER['DOCUMENT_ROOT'];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatItem(array $row, string $today, int $showingId): array
    {
        $label = $row['enabled']
            ? AnnouncementSchedule::label(start: $row['schedule_start'], end: $row['schedule_end'], today: $today)
            : 'Inactive';
        $isWaiting = $label === 'Live' && (int) $row['id'] !== $showingId;
        $label = $isWaiting ? 'Waiting' : $label;

        return [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'body' => $row['body'],
            'buttonText' => $row['button_text'] ?? '',
            'linkType' => $row['link_type'],
            'linkPageId' => $row['link_page_id'] !== null ? (int) $row['link_page_id'] : '',
            'linkUrl' => $row['link_url'] ?? '',
            'enabled' => (bool) $row['enabled'],
            'sortOrder' => (int) $row['sort_order'],
            'scheduleStart' => $row['schedule_start'] ?? '',
            'scheduleEnd' => $row['schedule_end'] ?? '',
            'showFrom' => $this->shortDate($row['schedule_start']),
            'showUntil' => $this->shortDate($row['schedule_end']),
            'imageUrl' => AnnouncementImage::url($row['image_name'] ?? null),
            'thumb_list' => $this->listThumb($row['image_name'] ?? null, 'list'),
            'thumb_grid' => $this->listThumb($row['image_name'] ?? null, 'grid'),
            'edit_url' => $this->getBasePath() . 'announcements/edit/?id=' . (int) $row['id'],
            'statusBadge' => $this->statusBadge($label),
        ];
    }

    /** The thumbnail the lists show: core's Image picks the best of AVIF, WebP and JPG */
    private function listThumb(?string $name, string $kind): string
    {
        $path = AnnouncementImage::path($name);

        return $path === null ? '' : $this->osmium->imagePath($path . '-' . $kind);
    }

    private function shortDate(?string $date): string
    {
        return $date ? \date('d M Y', (\strtotime($date) ?: 0)) : '';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRecentItem(array $row): array
    {
        $changed = \max((string) ($row['updated_at'] ?? ''), (string) ($row['deleted_at'] ?? ''), (string) $row['created_at']);

        return [
            'id' => (int) $row['id'],
            'deleted_at' => $row['deleted_at'] ?? null,
            'title' => $row['title'],
            'updatedDate' => \date('j M Y, g:ia', (\strtotime($changed) ?: 0)),
            'changed_by' => $row['changed_by'] ?? null,
            'changed_by_avatar' => $row['changed_by_avatar'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatDeletedItem(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'deletedDate' => \date('d M Y', (\strtotime((string) $row['deleted_at']) ?: 0)),
            'changed_by' => $row['changed_by'] ?? null,
            'changed_by_avatar' => $row['changed_by_avatar'] ?? null,
        ];
    }

    private function statusBadge(string $label): string
    {
        $colour = match ($label) {
            'Live' => 'success',
            'Scheduled', 'Waiting' => 'info',
            default => 'secondary',
        };

        return '<span class="badge bg-label-' . $colour . '">' . \htmlspecialchars($label) . '</span>';
    }

    private function logChange(string $action, int $id, string $name): void
    {
        $this->admin->model->changelog->log(
            description: $action . ': ' . $name,
            recordType: self::RECORD_TYPE,
            recordId: $id,
        );
    }

    private function database(): OsmiumPDO
    {
        $database = $this->osmium->dataSource;
        $isMissing = $database === null;
        if ($isMissing) throw new \LogicException('The database is not connected');

        return $database;
    }
}
