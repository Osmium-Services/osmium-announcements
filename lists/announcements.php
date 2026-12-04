<?php

declare(strict_types=1);

use Osmium\Modules\Admin\Core\ListView;

/**
 * Announcement lists, rendered by Osmium\Modules\Admin\Core\ListView. Row fields (statusBadge...) are
 * prepared by AnnouncementsController.
 */
require_once 'app/core/admin/services/ChangedByCell.php';

$changedByColumn = ['key' => 'changed_by', 'label' => '', 'type' => 'html', 'sortable' => false, 'render' => fn(array $row, array $context): string => \Osmium\Modules\Admin\Services\ChangedByCell::html($row, (string)($context['avatarUrl'] ?? ''))];

return [
    'active' => [
        'id' => 'osmium-announcements',
        'title' => 'Announcements',
        'noun' => ['announcement', 'announcements'],
        'endpoint' => 'announcements/action/',
        'presence' => 'announcement',
        'note' => 'Only one announcement shows at a time: the live one highest in this list. Scheduled announcements appear and disappear by themselves.',
        'emptyText' => 'No announcements yet - use Add Announcement to create one.',
        'order' => null, // Server order: display order, then oldest first
        'grid' => require __DIR__ . '/../grids/announcements.php',
        'columns' => [
            ['key' => 'thumb_list', 'label' => '', 'type' => 'image', 'altKey' => 'title', 'sortable' => false, 'hideBelow' => 'md'],
            ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'strong' => true, 'fill' => true],
            ['key' => 'showFrom', 'label' => 'From', 'type' => 'text', 'nowrap' => true, 'hideBelow' => 'md'],
            ['key' => 'showUntil', 'label' => 'Until', 'type' => 'text', 'nowrap' => true, 'hideBelow' => 'md'],
            ['key' => 'statusBadge', 'label' => 'Status', 'type' => 'raw', 'nowrap' => true],
            ['key' => 'sortOrder', 'label' => 'Order', 'type' => 'text', 'nowrap' => true, 'hideBelow' => 'md'],
        ],
        'actions' => [
            ['label' => 'Edit', 'icon' => 'bx-edit-alt', 'url' => '{edit_url}'],
            [
                'label' => 'Activate',
                'icon' => 'bx-show',
                'action' => 'enable',
                'visible' => fn(array $row, array $context): bool => !$row['enabled'],
            ],
            [
                'label' => 'Deactivate',
                'icon' => 'bx-hide',
                'action' => 'disable',
                'visible' => fn(array $row, array $context): bool => (bool) $row['enabled'],
            ],
            [
                'label' => 'Delete',
                'icon' => 'bx-trash',
                'action' => 'delete',
                'confirm' => 'Delete this announcement? It can be restored from Deleted Announcements.',
                'danger' => true,
            ],
        ],
    ],

    'recent' => [
        'id' => 'osmium-announcements-recent',
        'title' => 'Recent Changes',
        'noun' => ['announcement', 'announcements'],
        'icon' => 'bx-time-five',
        'rowClass' => static fn(array $row): string => empty($row['deleted_at']) ? '' : 'table-danger',
        'endpoint' => 'announcements/action/',
        'collapsible' => ['label' => 'Recent Changes ({count})'],
        'hideWhenEmpty' => false,
        'columns' => [
            $changedByColumn,
            ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'strong' => true, 'fill' => true],
            ['key' => 'updatedDate', 'label' => 'Updated', 'type' => 'text', 'small' => true, 'nowrap' => true],
        ],
    ],

    'deleted' => ListView::deletedPreset([
        'id' => 'osmium-announcements-deleted',
        'title' => 'Deleted Announcements',
        'noun' => ['item', 'items'],
        'endpoint' => 'announcements/action/',
        'hideWhenEmpty' => false,
        'headerButton' => [
            'label' => 'Purge All',
            'icon' => 'bx-trash',
            'class' => 'btn-outline-danger',
            'action' => 'purge_deleted',
            'confirm' => 'Permanently delete all deleted announcements? This cannot be undone!',
            'visible' => fn(array $rows, array $context): bool => (bool) $context['isAdmin'],
        ],
        'columns' => [
            $changedByColumn,
            ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'strong' => true, 'fill' => true],
            ['key' => 'deletedDate', 'label' => 'Deleted', 'type' => 'text', 'small' => true, 'nowrap' => true],
        ],
    ]),
];
