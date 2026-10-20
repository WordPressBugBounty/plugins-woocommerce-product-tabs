<?php

namespace Barn2\Plugin\WC_Product_Tabs_Free\Admin;

use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Admin\Help_Scout_Beacon;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Admin\Plugin_Promo;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Admin\Sale_Notice;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Admin\Settings_API_Helper;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Plugin\Plugin;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Registerable;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Service\Standard_Service;
use Barn2\Plugin\WC_Product_Tabs_Free\Dependencies\Lib\Service\Service_Container;

/**
 * Handles general admin functions.
 *
 * @package   Barn2\woocommerce-product-tabs
 * @author    Barn2 Plugins <support@barn2.com>
 * @license   GPL-3.0
 * @copyright Barn2 Media Ltd
 */
class Admin_Controller implements Registerable, Standard_Service {

	use Service_Container;

	private $plugin;
	private $plugin_name;
	private $version;
	private $settings_page;

	public function __construct( Plugin $plugin ) {
		$this->plugin      = $plugin;
		$this->plugin_name = $plugin->get_slug();
		$this->version     = $plugin->get_version();
	}

	public function register() {
		$this->register_services();
		$this->start_all_services();
		// Extra links on Plugins page
		add_filter( 'plugin_action_links_' . $this->plugin->get_basename(), [ $this, 'add_settings_link' ] );
		add_filter( 'plugin_row_meta', [ $this, 'add_meta_links' ], 10, 2 );

		// Admin scripts
		add_action( 'admin_enqueue_scripts', [ $this, 'settings_page_scripts' ] );

		// The Beacon's edit.php hook is shared by every post type's list table, so restrict it to ours.
		add_filter( 'barn2_helpscout_beacon_should_render', [ $this, 'limit_beacon_to_product_tabs_list' ], 10, 2 );

		// The sale banner design shows the discount as "30% OFF".
		add_filter( 'gettext_barn2-lib', [ $this, 'uppercase_sale_notice_off' ] );
	}

	/**
	 * Uppercases "off" in the sale banner's discount wording (title and button).
	 *
	 * @param string $translation
	 * @return string
	 */
	public function uppercase_sale_notice_off( $translation ) {
		return str_replace( '%% off', '%% OFF', $translation );
	}

	/**
	 * {@inheritdoc}
	 */
	public function add_services() {
		$this->add_service( 'plugin_promo', new Plugin_Promo( $this->plugin ) );
		$this->add_service(
			'sale_notice',
			new Sale_Notice(
				[
					'plugin_slug' => 'woocommerce-product-tabs',
					'plugin_file' => $this->plugin->get_file(),
					'product_url' => 'https://barn2.com/wordpress-plugins/woocommerce-product-tabs/',
					'pro_name'    => 'WooCommerce Product Tabs',
					'screens'     => [ 'edit-woo_product_tab', 'admin_page_wta_settings' ],
				]
			)
		);
		$this->add_service( 'settings_page', new Settings_Page( $this->plugin ) );
		$this->add_service( 'single_tab', new Single_Tab() );
		$this->add_service( 'product_editor_tabs', new Product_Editor_Tabs( $this->plugin->get_dir_path() ) );
		$this->add_service(
			'helpscout_beacon',
			new Help_Scout_Beacon(
				$this->plugin,
				[
					'screen_hooks' => [ 'admin_page_wta_settings', 'edit.php' ],
					'capability'   => 'manage_options',
				]
			)
		);
	}

	/**
	 * Adds a setting link on the Plugins list.
	 *
	 * @param array $links
	 * @return array
	 */
	public function add_settings_link( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $this->plugin->get_settings_page_url() ),
				esc_html__( 'Settings', 'woocommerce-product-tabs' )
			)
		);
		return $links;
	}

	/**
	 * Adds a Pro version link on the Plugins list.
	 *
	 * @param array  $links
	 * @param string $file
	 * @return array
	 */
	public function add_meta_links( $links, $file ) {
		if ( $file === $this->plugin->get_basename() ) {
			$links[] = sprintf(
				'<a href="%1$s" target="_blank">%2$s</a>',
				esc_url( 'https://barn2.com/kb/woocommerce-product-tabs-free-documentation/' ),
				esc_html__( 'Docs', 'woocommerce-product-tabs' )
			);

			$links[] = sprintf(
				'<a href="%1$s" target="_blank"><strong>%2$s</strong></a>',
				esc_url( 'https://barn2.com/wordpress-plugins/woocommerce-product-tabs/?utm_source=settings&utm_medium=settings&utm_campaign=pluginsadmin&utm_content=wta-plugins' ),
				esc_html__( 'Pro version', 'woocommerce-product-tabs' )
			);
		}

		return $links;
	}

	/**
	 * The edit.php hook_suffix is shared by every post type's list table, so only allow
	 * the Beacon through on the Product Tabs list table, not Posts, Pages or other CPTs.
	 *
	 * @param bool   $should_render
	 * @param string $plugin_slug
	 * @return bool
	 */
	public function limit_beacon_to_product_tabs_list( $should_render, $plugin_slug ) {
		if ( $plugin_slug !== $this->plugin->get_slug() ) {
			return $should_render;
		}

		$screen = get_current_screen();

		if ( $screen && $screen->base === 'edit' ) {
			return $screen->id === 'edit-woo_product_tab';
		}

		return $should_render;
	}

	/**
	 * Enqueue the admin scripts and styles.
	 *
	 * @param string $hook
	 */
	public function settings_page_scripts( $hook ) {
		$screen = get_current_screen();

		$screen_ids = [ 'edit-woo_product_tab', 'admin_page_wta_settings', 'woo_product_tab' ];
		if ( in_array( $screen->id, $screen_ids ) ) {
			wp_enqueue_script( $this->plugin_name . '-settings', plugin_dir_url( __DIR__ ) . '../assets/js/admin/settings.js', [ 'jquery', 'wp-element', 'wp-api-fetch' ], $this->version, true );
		}

		if ( in_array( $screen->id, $screen_ids ) || ( $screen->id === 'product' && ! isset( $_GET['page'] ) ) ) {
			wp_enqueue_style( $this->plugin_name . '-tab', plugin_dir_url( __DIR__ ) . '../assets/css/admin/tab.css', [], $this->version, 'all' );

			// Artwork for the sale banner. Set here rather than in the stylesheet, so the build doesn't rewrite the paths.
			wp_add_inline_style(
				$this->plugin_name . '-tab',
				sprintf(
					'#barn2-sale-notice-woocommerce-product-tabs{--wta-sale-image-30:url("%1$s");--wta-sale-image-25:url("%2$s");}',
					esc_url( $this->plugin->get_dir_url() . 'assets/images/bf2026-30-off.png' ),
					esc_url( $this->plugin->get_dir_url() . 'assets/images/bf2026-25-off.png' )
				)
			);
		}
		if ( $screen->id === 'product' && ! isset( $_GET['page'] ) ) {
			wp_enqueue_script( $this->plugin_name . '-product', plugin_dir_url( __DIR__ ) . '../assets/js/admin/product.js', [ 'jquery' ], $this->version, true );
		}

		if ( preg_match( '/^toplevel_page_woocommerce-product-tabs(?:-\d+)?-setup-wizard$/', $screen->id ) ) {
			wp_enqueue_style( $this->plugin_name . '-tab', plugin_dir_url( __DIR__ ) . '../assets/css/admin/wizard.css', [], $this->version, 'all' );
			wp_enqueue_editor();
		}

		// Manually enqueue the promo style for the settings page
		if ( $screen->id === 'admin_page_wta_settings' ) {
			wp_enqueue_style( 'barn2-plugins-promo', \plugins_url( 'dependencies/barn2/barn2-lib/build/css/plugin-promo-styles.css', $this->plugin->get_file() ), [], $this->plugin->get_version(), 'all' );
		}
	}
}
