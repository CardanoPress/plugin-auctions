<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Auctions\Admin;
use CardanoPress\Auctions\Application;
use CardanoPress\Auctions\Manifest;
use WP_Dependencies;
use WP_UnitTestCase;

class ManifestTest extends WP_UnitTestCase
{
    protected string $root;

    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        // The core plugin registers the payment script the auction pages enqueue.
        require_once dirname(__DIR__, 2) . '/.cache/cardanopress/cardanopress.php';
    }

    public function set_up(): void
    {
        parent::set_up();

        $this->root = dirname(__DIR__, 2);

        require_once $this->root . '/dependencies/vendor/autoload_packages.php';

        if (! defined('CP_AUCTIONS_FILE')) {
            define('CP_AUCTIONS_FILE', $this->root . '/cardanopress-auctions.php');
        }

        $this->resetAssets();

        $application = new Application(CP_AUCTIONS_FILE);
        (new Admin($application->logger('admin')))->setupHooks();
        (new Manifest($this->root . '/assets/dist', '1.0.0'))->setupHooks();
    }

    public function tear_down(): void
    {
        $this->resetAssets();

        parent::tear_down();
    }

    protected function resetAssets(): void
    {
        $GLOBALS['wp_scripts'] = null;
        $GLOBALS['wp_styles'] = null;
    }

    /** @return array<string, string[]> */
    public function for_auction_pages(): array
    {
        return [
            'single auction' => ['single'],
            'auction archive' => ['archive'],
        ];
    }

    /**
     * The test site's theme provides no Bootstrap, so nothing stands in for the plugin's own assets.
     *
     * @dataProvider for_auction_pages
     */
    public function test_auction_pages_request_only_files_the_plugin_ships(string $page): void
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

        do_action('wp_enqueue_scripts');

        $this->assertContains('cardanopress-payment', wp_scripts()->queue);

        $url = plugin_dir_url(CP_AUCTIONS_FILE);
        $missing = [];

        foreach ([wp_scripts(), wp_styles()] as $assets) {
            foreach ($this->requested($assets) as $handle => $src) {
                if (0 !== strpos($src, $url)) {
                    continue;
                }

                $file = plugin_dir_path(CP_AUCTIONS_FILE) . strtok(substr($src, strlen($url)), '?');

                if (! file_exists($file)) {
                    $missing[] = $handle . ': ' . $src;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /** @return array<string, string> handle => source of every asset the page prints, dependencies included */
    protected function requested(WP_Dependencies $assets): array
    {
        $assets->all_deps($assets->queue);

        $sources = [];

        foreach ($assets->to_do as $handle) {
            $src = $assets->registered[$handle]->src ?? false;

            if (is_string($src) && '' !== $src) {
                $sources[$handle] = $src;
            }
        }

        return $sources;
    }
}
