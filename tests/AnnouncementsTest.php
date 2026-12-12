<?php

declare(strict_types=1);

namespace Tests\Services\OsmiumAnnouncements;

use Osmium\Services\OsmiumAnnouncements\Models\Announcement;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementAdminBar;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementHtml;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementImage;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementSchedule;
use Osmium\Services\OsmiumAnnouncements\Models\Announcements;
use Tests\Integration\DatabaseTestCase;

require_once __DIR__ . '/../models/AnnouncementAdminBar.php';
require_once __DIR__ . '/../../../core/library/ImageTools.php';
require_once __DIR__ . '/../models/AnnouncementImage.php';
require_once __DIR__ . '/../models/AnnouncementHtml.php';
require_once __DIR__ . '/../models/AnnouncementSchedule.php';
require_once __DIR__ . '/../models/Announcement.php';
require_once __DIR__ . '/../models/Announcements.php';

/**
 * The date and HTML rules on their own, and what a theme gets from Announcements::active() against the installed table
 * (rolled back with each test; the service must be installed).
 */
class AnnouncementsTest extends DatabaseTestCase
{
    private const DETAILS = [
        'title' => 'T', 'body' => '<p>B</p>', 'buttonText' => null, 'linkType' => 'none', 'linkPageId' => null,
        'linkUrl' => null, 'enabled' => true, 'sortOrder' => 0, 'scheduleStart' => null, 'scheduleEnd' => null,
    ];

    public function test_dates_include_both_ends_and_label_what_an_admin_sees(): void
    {
        $this->assertTrue(AnnouncementSchedule::isLive(start: '2030-12-20', end: '2031-01-02', today: '2030-12-20'));
        $this->assertTrue(AnnouncementSchedule::isLive(start: '2030-12-20', end: '2031-01-02', today: '2031-01-02'));
        $this->assertTrue(AnnouncementSchedule::isLive(start: null, end: null, today: '2030-06-01'));
        $this->assertSame('Scheduled', AnnouncementSchedule::label(start: '2030-12-20', end: null, today: '2030-12-19'));
        $this->assertSame('Ended', AnnouncementSchedule::label(start: null, end: '2031-01-02', today: '2031-01-03'));
    }

    public function test_a_picture_is_saved_with_its_copies_and_removed_with_its_folder(): void
    {
        $root = \sys_get_temp_dir() . '/announcement-image-' . \uniqid();
        $source = $root . '-source.jpg';
        \imagejpeg(\imagecreatetruecolor(2000, 1000), $source);

        $name = AnnouncementImage::save(sourcePath: $source, title: 'Christmas!', originalName: 'Snow Scene.JPG', root: $root);
        $dir = $root . AnnouncementImage::DIR . 'christmas/';

        $this->assertSame('christmas/snow-scene', $name);
        $size = \getimagesize($dir . 'snow-scene.jpg');
        $this->assertIsArray($size);
        $this->assertSame(1200, $size[0]);
        $this->assertFileExists($dir . 'snow-scene-list.jpg');
        $this->assertSame('/announcements/christmas/snow-scene', AnnouncementImage::path($name));
        $this->assertNull(AnnouncementImage::path('../x'));

        AnnouncementImage::remove(name: $name, root: $root);
        $this->assertDirectoryDoesNotExist($dir);

        \unlink($source);
        \rmdir($root . AnnouncementImage::DIR);
        \rmdir($root . '/assets/images');
        \rmdir($root . '/assets');
        \rmdir($root);
    }

    public function test_the_next_upcoming_one_is_the_soonest_to_start(): void
    {
        $rows = [
            ['id' => 1, 'schedule_start' => null, 'schedule_end' => '2026-01-01'],
            ['id' => 2, 'schedule_start' => '2027-03-01', 'schedule_end' => null],
            ['id' => 3, 'schedule_start' => '2026-12-10', 'schedule_end' => null],
        ];

        $next = AnnouncementSchedule::nextUpcoming($rows, '2026-12-04');
        $this->assertNotNull($next);
        $this->assertSame(3, $next['id']);
        $this->assertNull(AnnouncementSchedule::nextUpcoming($rows, '2027-04-01'));
    }

    public function test_unsafe_html_is_removed(): void
    {
        $clean = AnnouncementHtml::clean('<p onclick="x()">Hi <script>bad()</script><a href="javascript:x()">there</a></p>');

        $this->assertSame('<p>Hi there</p>', $clean);
    }

    public function test_only_the_first_live_one_in_display_order_shows(): void
    {
        $row = static fn(string $title, ?string $start, ?string $end): array => ['title' => $title, 'schedule_start' => $start, 'schedule_end' => $end];
        $rows = [$row('Ended', null, '2030-01-01'), $row('First', null, null), $row('Second', null, null)];

        $first = AnnouncementSchedule::firstLive(rows: $rows, today: '2030-06-01');
        $this->assertNotNull($first);
        $this->assertSame('First', $first['title']);
        $this->assertNull(AnnouncementSchedule::firstLive(rows: [$rows[0]], today: '2030-06-01'));
    }

    public function test_a_theme_gets_one_announcement_from_the_installed_table(): void
    {
        $model = new Announcement($this->db);
        $model->create(['title' => 'Winner', 'sortOrder' => 0, 'linkType' => 'url', 'linkUrl' => '/contact-us/'] + self::DETAILS);
        $this->db->query('UPDATE ' . $this->db->tablePrefix() . 'announcements SET enabled = 0 WHERE title <> :title');
        $this->db->bind(param: ':title', value: 'Winner');
        $this->db->execute();

        AnnouncementAdminBar::forgetShown();
        $current = (new Announcements($this->db))->current(today: '2030-06-01');

        $this->assertNotNull($current);
        $this->assertSame('Winner', $current['title']);
        $this->assertSame('/contact-us/', $current['url']);
        $this->assertTrue(AnnouncementAdminBar::wasShown());
    }
}
