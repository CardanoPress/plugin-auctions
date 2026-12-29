<?php

/**
 * The template for displaying the auction wallet balance.
 *
 * This can be overridden by copying it to yourtheme/cardanopress/auctions/part/wallet-balance.php.
 *
 * @package ThemePlate
 * @since   0.1.0
 */

if (empty($address) || ! is_string($address)) {
    return;
}

if (! isset($unit) || '' === $unit) {
    $unit = 'lovelace';
}

// The same check as Application::usableAddress(), as a theme's copy also works while Auctions is not active.
$address = trim($address, " \f\n\r\t\v\0");

if (1 !== preg_match('/^[A-Za-z0-9_]+$/D', $address) || ! in_array($unit, ['ada', 'lovelace'], true)) {
    return;
}

$attributes = 'address="' . esc_attr($address) . '" unit="' . esc_attr($unit) . '"';

?>

<span><?php echo do_shortcode('[cardanopress_wallet_balance ' . $attributes . ']'); ?></span>
