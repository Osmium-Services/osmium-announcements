<?php

declare(strict_types=1);

namespace Tests\Services\OsmiumAnnouncements;

use Osmium\Services\OsmiumAnnouncements\Models\Announcement;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementAdminBar;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementHtml;
use Osmium\Services\OsmiumAnnouncements\Models\AnnouncementSchedule;
use Osmium\Services\OsmiumAnnouncements\Models\Announcements;
use Tests\Integration\DatabaseTestCase;

require_once __DIR__ . '/../models/AnnouncementAdminBar.php';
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

    public function test_unsafe_html_is_removed(): void
    {
        $clean = AnnouncementHtml::clean('<p onclick="x()">Hi <script>bad()</script><a href="javascript:x()">there</a></p>');

        $this->assertSame('<p>Hi there</p>', $clean);
    }

    public function test_a_theme_gets_only_enabled_live_announcements_in_order(): void
    {
        $model = new Announcement($this->db);
        $model->create(['title' => 'Second', 'sortOrder' => 902, 'linkType' => 'url', 'linkUrl' => '/contact-us/', 'buttonText' => 'Contact'] + self::DETAILS);
        $model->create(['title' => 'First', 'sortOrder' => 901] + self::DETAILS);
        $model->create(['title' => 'Off', 'enabled' => false] + self::DETAILS);
        $model->create(['title' => 'Later', 'scheduleStart' => '2999-01-01'] + self::DETAILS);

        AnnouncementAdminBar::forgetShown();
        $live = (new Announcements($this->db))->active(today: '2030-06-01');
        $titles = \array_values(\array_intersect(\array_column($live, 'title'), ['First', 'Second', 'Off', 'Later']));

        $this->assertSame(['First', 'Second'], $titles);
        $this->assertSame('/contact-us/', \array_column($live, 'url', 'title')['Second']);
        $this->assertTrue(AnnouncementAdminBar::wasShown());
    }
}
