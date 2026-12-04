<?php

declare(strict_types=1);

namespace Pair\Admin;

use Pair\Contract\HasHooks;
use Pair\Migrator;
use Pair\Service\Recommender;

use const Pair\PAIR_DIR;
use const Pair\PAIR_URL;
use const Pair\VERSION;

defined('ABSPATH') || exit;

/**
 * A single, sectioned settings screen under the WooCommerce menu, with inline
 * help and fields that reveal themselves as you enable each block.
 */
final class Settings implements HasHooks
{
    private const PAGE   = 'pair-settings';
    private const OPTION = Migrator::OPTION_SETTINGS;

    /** @var array<int, string> */
    private const STRATEGIES = Recommender::STRATEGIES;

    private ?ProUpsell $proUpsell = null;

    private function proUpsell(): ProUpsell
    {
        return $this->proUpsell ??= new ProUpsell();
    }

    public function registerHooks(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_filter('plugin_action_links_' . plugin_basename(\Pair\PLUGIN_FILE), [$this, 'actionLinks']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        $this->proUpsell()->registerHooks();
    }

    /**
     * @param array<int|string, string> $links
     * @return array<int|string, string>
     */
    public function actionLinks(array $links): array
    {
        array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=' . self::PAGE)), esc_html__('Pair recommendations', 'plogins-pair')));

        return $links;
    }

    public function addMenuPage(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Pair recommendations', 'plogins-pair'),
            __('Pair recommendations', 'plogins-pair'),
            'manage_woocommerce',
            self::PAGE,
            [$this, 'renderPage'],
        );
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'woocommerce_page_' . self::PAGE) {
            return;
        }

        wp_enqueue_style('pair-admin', PAIR_URL . 'assets/css/admin.css', [], VERSION);
        wp_enqueue_script('pair-admin', PAIR_URL . 'assets/js/admin.js', [], VERSION, true);
    }

    public function registerSettings(): void
    {
        register_setting(
            self::PAGE,
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize'],
            ],
        );

        add_filter(
            'option_page_capability_' . self::PAGE,
            static fn (): string => 'manage_woocommerce',
        );
    }

    /**
     * @param mixed $raw
     * @return array<string, mixed>
     */
    public function sanitize(mixed $raw): array
    {
        if (! is_array($raw)) {
            $raw = [];
        }

        $strategy = static function (mixed $value): string {
            $value = is_string($value) ? sanitize_key($value) : 'related';

            return in_array($value, self::STRATEGIES, true) ? $value : 'related';
        };

        $text = static fn (mixed $value): string => isset($value) ? sanitize_text_field((string) $value) : '';

        return [
            'enabled'              => ! empty($raw['enabled']),
            'show_on_single'       => ! empty($raw['show_on_single']),
            'single_strategy'      => $strategy($raw['single_strategy'] ?? 'related'),
            'single_heading'       => $text($raw['single_heading'] ?? ''),
            'replace_related'      => ! empty($raw['replace_related']),
            'show_on_cart'         => ! empty($raw['show_on_cart']),
            'cart_strategy'        => $strategy($raw['cart_strategy'] ?? 'related'),
            'cart_heading'         => $text($raw['cart_heading'] ?? ''),
            'show_recently_viewed' => ! empty($raw['show_recently_viewed']),
            'recently_on_single'   => ! empty($raw['recently_on_single']),
            'recently_on_cart'     => ! empty($raw['recently_on_cart']),
            'recently_heading'     => $text($raw['recently_heading'] ?? ''),
            'count'                => max(1, min(12, isset($raw['count']) ? (int) $raw['count'] : 3)),
            'columns'              => max(1, min(6, isset($raw['columns']) ? (int) $raw['columns'] : 3)),
            'in_stock_only'        => ! empty($raw['in_stock_only']),
        ];
    }

    public function renderPage(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $s           = $this->settings();
        $strategies  = $this->strategyLabels();
        $pro         = $this->proUpsell();

        require PAIR_DIR . 'templates/settings.php';
    }

    /**
     * Human labels for the strategy select.
     *
     * @return array<string, string>
     */
    private function strategyLabels(): array
    {
        return [
            'related'     => __('Same category (by popularity)', 'plogins-pair'),
            'tags'        => __('Shared tags', 'plogins-pair'),
            'bestsellers' => __('Best sellers', 'plogins-pair'),
            'newest'      => __('Newest products', 'plogins-pair'),
            'recently'    => __('Recently viewed by the shopper', 'plogins-pair'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $stored = get_option(self::OPTION, []);
        if (! is_array($stored)) {
            $stored = [];
        }

        /** @var array<string, mixed> $defaults */
        $defaults = require PAIR_DIR . 'config/defaults.php';

        return array_merge($defaults, $stored);
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Pair - Product Recommendations for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'plogins-pair'),
                '<a href="https://plogins.com/plogins-pair/privacy/">plogins.com/plogins-pair/privacy/</a>',
            ))),
        );
    }
}
