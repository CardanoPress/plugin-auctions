<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Auctions\Admin;
use CardanoPress\Auctions\Application;
use CardanoPress\Auctions\Templates;
use WP_UnitTestCase;

class TemplatesTest extends WP_UnitTestCase
{
    public const THEME_TEMPLATE = '/themes/active/index.php';

    protected Templates $templates;

    protected function setUp(): void
    {
        parent::setUp();

        require_once getcwd() . '/dependencies/vendor/autoload_packages.php';

        if (! defined('CP_AUCTIONS_FILE')) {
            define('CP_AUCTIONS_FILE', dirname(__DIR__, 2) . '/cardanopress-auctions.php');
        }

        $application = new Application(CP_AUCTIONS_FILE);
        (new Admin($application->logger('admin')))->setupHooks();

        $this->templates = new Templates(dirname(__DIR__, 2) . '/templates');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function for_auction_pages(): array
    {
        return [
            'single auction' => ['single', 'single-auction.php'],
            'auction archive' => ['archive', 'archive-auction.php'],
        ];
    }

    protected function visit(string $page): void
    {
        if ('single' === $page) {
            $postId = self::factory()->post->create([
                'post_type' => 'auction',
                'post_status' => 'publish',
            ]);

            $this->go_to((string) get_permalink($postId));
        } else {
            $this->go_to((string) get_post_type_archive_link('auction'));
        }
    }

    /** @dataProvider for_auction_pages */
    public function test_keeps_the_theme_template_while_core_is_not_running(string $page): void
    {
        // AuctionValuesTest loads core into this process, so the core plugin's absence is stood in for here.
        $application = new class (CP_AUCTIONS_FILE) extends Application {
            public function isReady(): bool
            {
                return false;
            }
        };
        $this->assertFalse($application->isReady());

        $this->visit($page);

        $this->assertSame(self::THEME_TEMPLATE, $this->templates->loadCustomTemplate(self::THEME_TEMPLATE));
    }

    /** @dataProvider for_auction_pages */
    public function test_loads_the_plugin_template_while_core_is_running(string $page, string $file): void
    {
        new class (CP_AUCTIONS_FILE) extends Application {
            public function isReady(): bool
            {
                return true;
            }
        };

        $this->visit($page);

        $this->assertSame(
            dirname(__DIR__, 2) . '/templates/' . $file,
            $this->templates->loadCustomTemplate(self::THEME_TEMPLATE)
        );
    }
}
