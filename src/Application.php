<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace CardanoPress\Auctions;

use CardanoPress\Foundation\AbstractApplication;
use CardanoPress\Traits\Configurable;
use CardanoPress\Traits\Enqueueable;
use CardanoPress\Traits\Instantiable;
use CardanoPress\Traits\Templatable;

class Application extends AbstractApplication
{
    use Configurable;
    use Enqueueable;
    use Instantiable;
    use Templatable {
        template as private loadTemplate;
    }

    /** The templates that print an auction's address or amount. */
    private const VALUE_TEMPLATES = ['bid-form', 'part/wallet-balance', 'wallet-details'];

    /** What counts as a space around a value, the same on every PHP version. */
    private const SPACES = " \f\n\r\t\v\0";

    protected function initialize(): void
    {
        $this->setInstance($this);

        $path = plugin_dir_path($this->getPluginFile());
        $this->admin = new Admin($this->logger('admin'));
        $this->manifest = new Manifest($path . 'assets/dist', $this->getData('Version'));
        $this->templates = new Templates($path . 'templates');
    }

    public function setupHooks(): void
    {
        $this->admin->setupHooks();
        $this->manifest->setupHooks();
        $this->templates->setupHooks();

        add_action('cardanopress_loaded', [$this, 'init']);
    }

    public function init(): void
    {
        load_plugin_textdomain($this->getData('TextDomain'));
    }

    public function isReady(): bool
    {
        $function = function_exists('cardanoPress');
        $namespace = 'PBWebDev\\CardanoPress\\';
        $blockfrost = class_exists($namespace . 'Blockfrost');

        return $function && $blockfrost;
    }

    /**
     * Prints nothing for an auction whose address or amount is given but not usable. The check comes before
     * a template loads, so a theme's own copies get the same values.
     *
     * @param array<string, mixed> $variables
     */
    public function template(string $name, array $variables = []): void
    {
        // The loader finds the same file with extra slashes or "./" in its name.
        $template = implode('/', array_diff(explode('/', $name), ['', '.']));

        if (in_array($template, self::VALUE_TEMPLATES, true)) {
            foreach (['address' => 'usableAddress', 'amount' => 'usableAmount'] as $key => $usable) {
                if (! isset($variables[$key]) || '' === $variables[$key]) {
                    continue;
                }

                $variables[$key] = $this->$usable($variables[$key]);

                if ('' === $variables[$key]) {
                    return;
                }
            }
        }

        $this->loadTemplate($name, $variables);
    }

    /**
     * The address without spaces around it, or an empty string for a value that cannot be one:
     * every kind of Cardano address has only letters, digits and underscores.
     *
     * @param mixed $value
     */
    public function usableAddress($value): string
    {
        $address = is_string($value) ? trim($value, self::SPACES) : '';

        return 1 === preg_match('/^[A-Za-z0-9_]+$/D', $address) ? $address : '';
    }

    /**
     * The amount as it was saved, without spaces around it, or an empty string for a value
     * that is not a finite number above zero.
     *
     * @param mixed $value
     */
    public function usableAmount($value): string
    {
        $amount = is_scalar($value) && ! is_bool($value) ? trim((string) $value, self::SPACES) : '';

        return is_numeric($amount) && is_finite((float) $amount) && 0 < (float) $amount ? $amount : '';
    }
}
