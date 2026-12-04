<?php
namespace Barn2\Plugin\WC_Product_Tabs_Free;

/**
 * Utility functions for WooCommerce Product Tabs.
 *
 * @package   Barn2\woocommerce-product-tabs
 * @author    Barn2 Plugins <support@barn2.com>
 * @license   GPL-3.0
 * @copyright Barn2 Media Ltd
 */
final class Util {

	/**
	 * Checks the tab against the old version to see if it's global or not.
	 *
	 * @param int $tab_id
	 *
	 * @return string
	 */
	public static function is_tab_global( $tab_id ) {
		// In the older versions of the plugin, the _wpt_display_tab_globally meta doesn't exist
		if ( ! metadata_exists( 'post', $tab_id, '_wpt_display_tab_globally' ) ) {
			if ( get_post_meta( $tab_id, '_wpt_conditions_category', true ) ) {
				return 'no';
			} else {
				return 'yes';
			}
		} else {
			return get_post_meta( $tab_id, '_wpt_display_tab_globally', true );
		}
	}

	/**
	 * Combines the list of the categories with their child categories
	 *
	 * @param array $conditions_categories
	 *
	 * @return array
	 */
	public static function get_all_categories( $conditions_categories ) {

		if ( ! $conditions_categories || ! is_array( $conditions_categories ) ) {
			return [];
		}

		if ( is_array( $conditions_categories ) && empty( $conditions_categories ) ) {
			return [];
		}

		$child_categories = [];
		foreach ( $conditions_categories as $category ) {
			$child_terms = get_terms(
				[
					'child_of'   => $category,
					'hide_empty' => true,
					'taxonomy'   => 'product_cat',
					'fields'     => 'ids',
				]
			);

			if ( is_array( $child_terms ) ) {
				$child_categories = array_unique( array_merge( $child_categories, $child_terms ) );
			}
		}
		return array_unique( array_merge( $conditions_categories, $child_categories ) );
	}

	/**
	 * Determines if a tab has a custom content
	 *
	 * @param string $tab_key
	 * @param int $product_id
	 *
	 * @return boolean
	 */
	public static function is_tab_overridden( $tab_key, $product_id ) {

		if ( ! $tab_key || ! $product_id ) {
			return false;
		}

		$override_meta = get_post_meta( $product_id, '_wpt_override_' . $tab_key, true );

		// The _wpt_override key doesn't exist in the older version of the plugin and the best way
		// to check it, is to check for the _wpt_field_ meta for the product
		if ( empty( $override_meta ) && get_post_meta( $product_id, '_wpt_field_' . $tab_key, true ) ) {
			$override_meta = 'yes';
		}

		return 'yes' === $override_meta;
	}

	/**
	 * Get the tab post, preferring the tab ID over the slug.
	 *
	 * The slug can belong to tabs in more than one language, so when the ID is known it is always used.
	 *
	 * @param string $tab_slug The tab slug.
	 * @param int    $tab_id   The tab ID, if known.
	 *
	 * @return \WP_Post|null
	 */
	public static function get_tab_post( $tab_slug, $tab_id = 0 ) {
		if ( $tab_id ) {
			$tab_post = get_post( (int) $tab_id );

			if ( $tab_post instanceof \WP_Post && 'woo_product_tab' === $tab_post->post_type ) {
				return $tab_post;
			}
		}

		if ( ! $tab_slug ) {
			return null;
		}

		$tab_post = get_page_by_path( $tab_slug, OBJECT, 'woo_product_tab' );

		return $tab_post instanceof \WP_Post ? $tab_post : null;
	}

	/**
	 * Get the categories a tab is limited to.
	 *
	 * A translated tab (e.g. with WPML) has no category limit of its own unless it was set by hand,
	 * so in that case the limit of the original tab is used, with the categories mapped to the current language.
	 *
	 * @param int $tab_id The tab ID.
	 *
	 * @return array|string The category IDs, or an empty value if the tab has no category limit.
	 */
	public static function get_tab_condition_categories( $tab_id ) {
		$categories = get_post_meta( $tab_id, '_wpt_conditions_category', true );

		if ( ! empty( $categories ) || ! has_filter( 'wpml_object_id' ) ) {
			return $categories;
		}

		$original_id = (int) apply_filters( 'wpml_object_id', $tab_id, 'woo_product_tab', false, apply_filters( 'wpml_default_language', null ) );

		if ( ! $original_id || $original_id === (int) $tab_id ) {
			return $categories;
		}

		$original_categories = get_post_meta( $original_id, '_wpt_conditions_category', true );

		if ( empty( $original_categories ) || ! is_array( $original_categories ) ) {
			return $categories;
		}

		$mapped = [];
		foreach ( $original_categories as $category_id ) {
			$translated_id = apply_filters( 'wpml_object_id', (int) $category_id, 'product_cat', false );

			if ( $translated_id ) {
				$mapped[] = (int) $translated_id;
			}
		}

		// If none of the categories is translated, keep a limit that matches nothing, instead of showing the tab on every product.
		return $mapped ? array_values( array_unique( $mapped ) ) : [ -1 ];
	}

	/**
	 * Get the slug used in the product meta keys (`_wpt_field_` and `_wpt_override_`) of a tab.
	 *
	 * A product saves its own tab content under the slug of the tab. When the product is a translation
	 * (e.g. with WPML), its meta is copied from the original product, so it is saved under the slug of
	 * the original tab, which is different from the slug of the translated tab.
	 *
	 * @param \WP_Post $tab_post   The tab, in the current language.
	 * @param int      $product_id The product ID.
	 *
	 * @return string The slug of the tab, or the slug of the original tab if the product only has data for that.
	 */
	public static function get_product_meta_tab_slug( $tab_post, $product_id ) {
		$tab_slug = $tab_post->post_name;

		if ( ! $product_id || self::product_has_tab_meta( $product_id, $tab_slug ) || ! has_filter( 'wpml_object_id' ) ) {
			return $tab_slug;
		}

		$original_id = (int) apply_filters( 'wpml_object_id', $tab_post->ID, 'woo_product_tab', false, apply_filters( 'wpml_default_language', null ) );

		if ( ! $original_id || $original_id === (int) $tab_post->ID ) {
			return $tab_slug;
		}

		$original_slug = get_post_field( 'post_name', $original_id );

		if ( $original_slug && self::product_has_tab_meta( $product_id, $original_slug ) ) {
			return $original_slug;
		}

		return $tab_slug;
	}

	/**
	 * Whether the product has its own data saved for the tab slug.
	 *
	 * @param int    $product_id The product ID.
	 * @param string $tab_slug   The tab slug.
	 *
	 * @return bool
	 */
	private static function product_has_tab_meta( $product_id, $tab_slug ) {
		return metadata_exists( 'post', $product_id, '_wpt_override_' . $tab_slug ) || metadata_exists( 'post', $product_id, '_wpt_field_' . $tab_slug );
	}

	/**
	 * Get plugin option.
	 *
	 * @since 1.0.0
	 */
	public static function get_option( $key ) {
		if ( empty( $key ) ) {
			return;
		}

		$plugin_options = wp_parse_args( (array) get_option( 'wpt_options' ), [ 'description', 'hide_description', 'info', 'hide_info', 'review', 'hide_review', 'search_by_tabs', 'enable_accordion', 'accordion_shown_size', 'description_priority', 'info_priority', 'review_priority', 'license' ] );

		$value = null;

		if ( isset( $plugin_options[ $key ] ) ) {
			$value = $plugin_options[ $key ];
		}

		return $value;
	}

	public static function is_wpml_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ) {
			return false;
		}

		return true;
	}
}
