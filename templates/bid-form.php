<?php

/**
 * The template for displaying the bid form.
 *
 * This can be overridden by copying it to yourtheme/cardanopress/auctions/bid-form.php.
 *
 * @package ThemePlate
 * @since   0.1.0
 */

if (empty($address) || ! is_string($address) || ! is_scalar($amount ?? '')) {
    return;
}

if (empty($amount)) {
    $amount = 1;
}

// Keeps entities and text in brackets as they were written.
$encode = static function ($value): string {
    return strtr(htmlspecialchars((string) $value, ENT_QUOTES), ['[' => '&#x5B;', ']' => '&#x5D;']);
};

?>

<form
    x-data="paymentForm"
    data-address="<?php echo $encode($address); ?>"
    data-amount="<?php echo $encode($amount); ?>"
>
    <div class="my-3">
        <?php cPAuctions()->template('part/bid-amount'); ?>
    </div>

    <div class="my-3">
        <?php echo do_shortcode('[cardanopress_template name="part/payment-button" variables="text=Submit"]'); ?>
    </div>

    <div class="my-3">
        <?php echo do_shortcode('[cardanopress_template name="part/payment-output" if="transactionHash"]'); ?>
    </div>
</form>
