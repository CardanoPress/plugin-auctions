<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Auctions\Application;
use CardanoPress\Auctions\Templates;
use CardanoPress\TemplateLoader;
use Closure;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

class AuctionValuesTest extends WP_UnitTestCase
{
    private const MAINNET = 'addr1vyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgxca7aw';
    private const TESTNET = 'addr_test1vqqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgasfzjt';
    private const BYRON = 'Ae2tdPwUPEZFRbyhz3cpfC2CumGzNkFBN2L42rcUc2yjQpEkxDbkPodpMAi';
    private const TEMPLATES = ['wallet-details', 'bid-form', 'part/wallet-balance'];

    /** @var array<string, callable> */
    private array $shortcodes;
    /** @var array<int, array<string, string>> the attributes each balance shortcode received */
    private array $balances = [];
    /** How often WordPress took the text [noted] for a shortcode. */
    private int $noted = 0;
    private string $theme = '';

    public static function set_up_before_class(): void
    {
        parent::set_up_before_class();

        $root = dirname(__DIR__, 2);

        require_once $root . '/.cache/cardanopress/cardanopress.php';
        require_once $root . '/cardanopress-auctions.php';
    }

    public function set_up(): void
    {
        parent::set_up();

        // Another test's application may be the current one.
        $application = cpAuctions();
        Closure::bind(static function () use ($application): void {
            Application::$instance = $application;
        }, null, Application::class)();

        $this->shortcodes = $GLOBALS['shortcode_tags'];
        add_shortcode('cardanopress_wallet_balance', function ($attributes): string {
            $this->balances[] = (array) $attributes;

            return '12';
        });
        add_shortcode('noted', function (): string {
            $this->noted++;

            return 'NOTED';
        });
    }

    public function tear_down(): void
    {
        $GLOBALS['shortcode_tags'] = $this->shortcodes;

        parent::tear_down();

        if ('' !== $this->theme) {
            $this->rmdir($this->theme);
            $this->delete_folders($this->theme);
            wp_set_template_globals();
        }
    }

    /**
     * What a template prints when Auctions loads it.
     *
     * @param array<string, mixed> $variables
     */
    private function printed(string $template, array $variables): string
    {
        ob_start();
        cpAuctions()->template($template, $variables);

        return (string) ob_get_clean();
    }

    /** An attribute as a browser reads it. */
    private function attribute(string $html, string $tag, string $name): string
    {
        $tags = new WP_HTML_Tag_Processor($html);
        $this->assertTrue($tags->next_tag($tag), $html);

        return (string) $tags->get_attribute($name);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function for_addresses(): array
    {
        return [
            'mainnet' => [self::MAINNET, self::MAINNET],
            'test network' => [self::TESTNET, self::TESTNET],
            'all capitals' => [strtoupper(self::MAINNET), strtoupper(self::MAINNET)],
            'Byron' => [self::BYRON, self::BYRON],
            'spaces around it' => ['  ' . self::MAINNET . " \f\n", self::MAINNET],
        ];
    }

    /** @dataProvider for_addresses */
    public function test_shows_an_address(string $saved, string $shown): void
    {
        $details = $this->printed('wallet-details', ['address' => $saved]);
        $form = $this->printed('bid-form', ['address' => $saved, 'amount' => '2.5']);
        $this->printed('part/wallet-balance', ['address' => $saved]);

        $this->assertSame(['address' => $shown], json_decode($this->attribute($details, 'span', 'x-data'), true));
        $this->assertSame([
            ['address' => $shown, 'unit' => 'ada'],
            ['address' => $shown, 'unit' => 'lovelace'],
            ['address' => $shown, 'unit' => 'lovelace'],
        ], $this->balances);
        $this->assertSame($shown, $this->attribute($form, 'form', 'data-address'));
        $this->assertSame('2.5', $this->attribute($form, 'form', 'data-amount'));
    }

    /** @return array<string, array{0: string}> */
    public function for_other_text(): array
    {
        return [
            'words' => ['to be announced'],
            'words after an address' => [self::MAINNET . ' title=note'],
            'double quotes' => [self::MAINNET . '" title="note'],
            'single quotes' => [self::MAINNET . "' title='note"],
            'an entity' => [self::MAINNET . '&quot;note'],
            'markup' => [self::MAINNET . '<b>note</b>'],
            'brackets' => [self::MAINNET . '[noted]'],
            'a quote and brackets' => [self::MAINNET . '"][noted][x "'],
            'brackets as entities' => [self::MAINNET . '&#91;noted&#93;'],
            'a line break' => [self::MAINNET . "\n" . self::MAINNET],
            'a handle' => ['$handle'],
        ];
    }

    /** @return array<string, array{0: mixed}> */
    public function for_unusable_addresses(): array
    {
        return $this->for_other_text() + [
            'only spaces' => ['  '],
            'a list' => [[self::MAINNET]],
            'an empty list' => [[]],
            'true' => [true],
            'false' => [false],
        ];
    }

    /**
     * @dataProvider for_unusable_addresses
     * @param mixed $saved
     */
    public function test_prints_nothing_without_a_usable_address($saved): void
    {
        foreach (self::TEMPLATES as $template) {
            $this->assertSame('', $this->printed($template, ['address' => $saved, 'amount' => '2.5']), $template);
        }

        $this->assertSame([], $this->balances);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public function for_amounts(): array
    {
        return [
            'decimals' => [['amount' => '2.5'], '2.5'],
            'a zero at the end' => [['amount' => '1.50'], '1.50'],
            'no leading zero' => [['amount' => '.5'], '.5'],
            'exponent' => [['amount' => '1e1'], '1e1'],
            'spaces around it' => [['amount' => " \f2 \f"], '2'],
            'a number' => [['amount' => 2.5], '2.5'],
            'missing' => [[], '1'],
            'null' => [['amount' => null], '1'],
            'empty' => [['amount' => ''], '1'],
        ];
    }

    /**
     * @dataProvider for_amounts
     * @param array<string, mixed> $saved
     */
    public function test_asks_for_the_amount(array $saved, string $asked): void
    {
        $form = $this->printed('bid-form', ['address' => self::MAINNET] + $saved);

        $this->assertSame($asked, $this->attribute($form, 'form', 'data-amount'));
    }

    /** @return array<string, array{0: mixed}> */
    public function for_unusable_amounts(): array
    {
        return [
            'a word' => ['abc'],
            'words after a number' => ['2 title=note'],
            'a comma' => ['1,5'],
            'only spaces' => ['  '],
            'zero' => ['0'],
            'zero with decimals' => ['0.0'],
            'the number zero' => [0],
            'below zero' => ['-5'],
            'too large a number' => ['1e309'],
            'infinity' => [INF],
            'true' => [true],
            'false' => [false],
            'a list' => [['2']],
            'an empty list' => [[]],
        ];
    }

    /**
     * @dataProvider for_unusable_amounts
     * @param mixed $saved
     */
    public function test_prints_nothing_without_a_usable_amount($saved): void
    {
        $values = ['address' => self::MAINNET, 'amount' => $saved];

        foreach (self::TEMPLATES as $template) {
            $this->assertSame('', $this->printed($template, $values), $template);
        }
    }

    /** A theme whose copies print the values they get. */
    private function useThemeWithCopies(): void
    {
        $this->theme = get_temp_dir() . uniqid('theme-');

        foreach (array_merge(self::TEMPLATES, ['other', 'part/other']) as $template) {
            $file = $this->theme . '/cardanopress/auctions/' . $template . '.php';
            wp_mkdir_p(dirname($file));
            file_put_contents($file, '<?php echo wp_json_encode([$address, $amount]);');
        }

        add_filter('stylesheet_directory', function (): string {
            return $this->theme;
        });
        wp_set_template_globals();
    }

    /** @return array<string, array{0: string}> */
    public function for_names(): array
    {
        return [
            'wallet details' => ['wallet-details'],
            'bid form' => ['bid-form'],
            'wallet balance' => ['part/wallet-balance'],
            'a dot in front' => ['./bid-form'],
            'dots and slashes in front' => ['.//.//wallet-details'],
            'two slashes' => ['part//wallet-balance'],
            'a dot between slashes' => ['part/./wallet-balance'],
        ];
    }

    /** @dataProvider for_names */
    public function test_a_theme_copy_gets_the_same_values(string $name): void
    {
        $this->useThemeWithCopies();

        $values = ['address' => ' ' . self::MAINNET, 'amount' => ' 2.5'];

        $this->assertSame([self::MAINNET, '2.5'], json_decode($this->printed($name, $values), true));
        $this->assertSame('', $this->printed($name, ['address' => 'to be announced'] + $values));
        $this->assertSame('', $this->printed($name, ['amount' => '1,5'] + $values));
    }

    public function test_leaves_the_values_of_other_templates_alone(): void
    {
        $this->useThemeWithCopies();

        foreach (['other', './other', 'part//other'] as $name) {
            $values = ['address' => ' 1 Main Street', 'amount' => '1,5'];

            $this->assertSame(array_values($values), json_decode($this->printed($name, $values), true), $name);
        }
    }

    public function test_loads_no_template_for_a_name_the_framework_refuses(): void
    {
        $this->useThemeWithCopies();

        foreach (['/bid-form', '../auctions/bid-form', 'part/../bid-form', 'part\\wallet-balance'] as $name) {
            $this->assertSame('', $this->printed($name, ['address' => self::MAINNET, 'amount' => '2.5']), $name);
        }
    }

    /**
     * What a template prints when something other than Auctions loads it, such as another plugin.
     *
     * @param array<string, mixed> $variables
     */
    private function printedElsewhere(string $template, array $variables): string
    {
        ob_start();
        (new TemplateLoader(new Templates(dirname(__DIR__, 2) . '/templates')))->load($template, $variables);

        return (string) ob_get_clean();
    }

    /**
     * The page holds the markup twice: as printed, and from a shortcode that cleans it first.
     * It is searched for shortcodes twice.
     */
    private function assertShowsBracketsAsWritten(string $html): void
    {
        add_shortcode('cleaned', static function () use ($html): string {
            $tags = ['form' => ['data-address' => true, 'data-amount' => true], 'span' => ['x-data' => true]];

            return wp_kses($html, $tags);
        });

        do_shortcode(do_shortcode($html . '[cleaned]'));

        $this->assertSame(0, $this->noted);
    }

    /** @dataProvider for_other_text */
    public function test_wallet_details_keep_the_address_as_written_elsewhere(string $address): void
    {
        $details = $this->printedElsewhere('wallet-details', ['address' => $address]);
        $data = $this->attribute(do_shortcode($details), 'span', 'x-data');

        $this->assertSame(['address' => $address], json_decode($data, true));
        $this->assertShowsBracketsAsWritten($details);
    }

    /** @dataProvider for_other_text */
    public function test_the_bid_form_keeps_its_values_as_written_elsewhere(string $text): void
    {
        $form = $this->printedElsewhere('bid-form', ['address' => $text, 'amount' => $text]);
        $tags = new WP_HTML_Tag_Processor(do_shortcode($form));

        $this->assertTrue($tags->next_tag('form'));
        $this->assertSame(['x-data', 'data-address', 'data-amount'], $tags->get_attribute_names_with_prefix(''));
        $this->assertSame($text, $tags->get_attribute('data-address'));
        $this->assertSame($text, $tags->get_attribute('data-amount'));
        $this->assertShowsBracketsAsWritten($form);
    }

    /**
     * @dataProvider for_unusable_addresses
     * @param mixed $address
     */
    public function test_the_wallet_balance_needs_a_usable_address_elsewhere($address): void
    {
        $this->assertSame('', $this->printedElsewhere('part/wallet-balance', compact('address')));
        $this->assertSame([], $this->balances);
    }

    /** @dataProvider for_addresses */
    public function test_the_wallet_balance_takes_an_address_elsewhere(string $saved, string $shown): void
    {
        $this->assertStringContainsString('12', $this->printedElsewhere('part/wallet-balance', ['address' => $saved]));
        $this->assertSame([['address' => $shown, 'unit' => 'lovelace']], $this->balances);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<int, string>}> */
    public function for_units(): array
    {
        return [
            'ada' => [['unit' => 'ada'], ['ada']],
            'lovelace' => [['unit' => 'lovelace'], ['lovelace']],
            'missing' => [[], ['lovelace']],
            'null' => [['unit' => null], ['lovelace']],
            'empty' => [['unit' => ''], ['lovelace']],
            'another unit' => [['unit' => 'euro'], []],
            'words' => [['unit' => 'ada title=note'], []],
            'an entity' => [['unit' => 'ada&quot;note'], []],
            'brackets' => [['unit' => 'ada[noted]'], []],
            'a quote and brackets' => [['unit' => 'ada"][noted][x "'], []],
            'a list' => [['unit' => ['ada']], []],
            'an empty list' => [['unit' => []], []],
            'zero' => [['unit' => '0'], []],
            'false' => [['unit' => false], []],
        ];
    }

    /**
     * @dataProvider for_units
     * @param array<string, mixed> $unit
     * @param array<int, string> $asked
     */
    public function test_the_wallet_balance_knows_two_units(array $unit, array $asked): void
    {
        $html = $this->printedElsewhere('part/wallet-balance', ['address' => self::MAINNET] + $unit);

        $this->assertSame($asked, array_column($this->balances, 'unit'));
        $this->assertSame([] === $asked, '' === $html);
        $this->assertSame(0, $this->noted);
    }

    /** @return array<string, array{0: mixed, 1: mixed, 2: bool}> */
    public function for_auction_page(): array
    {
        return [
            'an address and an amount' => [self::MAINNET, '2.5', true],
            'spaces around both' => [self::MAINNET . ' ', ' 2.5', true],
            'words for the address' => ['to be announced', '2.5', false],
            'a handle for the address' => ['$handle', '2.5', false],
            'a list for the address' => [[self::MAINNET], '2.5', false],
            'a word for the amount' => [self::MAINNET, 'abc', false],
            'a comma in the amount' => [self::MAINNET, '1,5', false],
            'zero for the amount' => [self::MAINNET, '0.0', false],
            'an amount below zero' => [self::MAINNET, '-5', false],
        ];
    }

    /**
     * @dataProvider for_auction_page
     * @param mixed $address
     * @param mixed $amount
     */
    public function test_the_auction_page_shows_wallet_and_bid_form_together_or_not_at_all(
        $address,
        $amount,
        bool $shown
    ): void {
        switch_theme('twentytwentyfive');

        $postId = self::factory()->post->create([
            'post_type' => 'auction',
            'post_status' => 'publish',
            'post_title' => 'Lot one',
            'post_content' => 'About lot one.',
        ]);
        update_post_meta($postId, 'auction_address', $address);
        update_post_meta($postId, 'auction_amount', $amount);
        $this->go_to((string) get_permalink($postId));

        ob_start();
        (static function (): void {
            require dirname(__DIR__, 2) . '/templates/single-auction.php';
        })();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('<h2>Lot one</h2>', $html);
        $this->assertStringContainsString('About lot one.', $html);

        foreach (['Balance:', 'Make a Bid', 'x-data="paymentForm"'] as $part) {
            $this->assertSame($shown, false !== strpos($html, $part), $part);
        }

        $this->assertSame($address, get_post_meta($postId, 'auction_address', true));
        $this->assertSame($amount, get_post_meta($postId, 'auction_amount', true));
    }

    public function test_a_list_prints_nothing_elsewhere(): void
    {
        foreach ([[], [self::MAINNET]] as $list) {
            $this->assertSame('', $this->printedElsewhere('wallet-details', ['address' => $list]));
            $this->assertSame('', $this->printedElsewhere('bid-form', ['address' => $list, 'amount' => '2.5']));
            $this->assertSame('', $this->printedElsewhere('bid-form', ['address' => self::MAINNET, 'amount' => $list]));
        }
    }
}
