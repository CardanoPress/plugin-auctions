<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace CardanoPress\Auctions;

use CardanoPress\Foundation\AbstractManifest;

class Manifest extends AbstractManifest
{
    public const HANDLE_PREFIX = 'cp-auctions-';

    protected function initialize(): void
    {
    }

    public function setupHooks(): void
    {
        parent::setupHooks();
        add_action('wp_enqueue_scripts', [$this, 'autoEnqueues'], 25);
    }

    public function autoEnqueues(): void
    {
        if (is_singular('auction') || is_post_type_archive('auction')) {
            wp_enqueue_script('cardanopress-payment');
        }
    }
}
