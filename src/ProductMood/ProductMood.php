<?php

/**
 * Product mood: Day Time / Night Time / Any Time.
 *
 * A product's mood is the `product_cat` term sitting directly under the
 * `mood` wrapper term (Daytime / Nighttime / Anytime), reached by walking up
 * from any of its assigned categories.
 *
 * Several gummies share a flavor name, so the mood is prefixed wherever
 * staff read product names ("Day Time – Strawberry & Watermelon"):
 *
 * - Order line items, as they're created at checkout. That saved name is what
 *   order emails/invoices, the admin order screen and the shipping/payment
 *   integrations read. Orders placed before this existed keep their names.
 * - WooCommerce Analytics: the Orders and Products reports (and their CSV
 *   exports, which read the same REST rows) and the Overview "Top products"
 *   leaderboard. These show the current product title, not the saved line
 *   item name, so they're prefixed at display time.
 *
 * Product titles on the storefront are left alone.
 *
 * @package Delta9DigitalBlocksPlugin\ProductMood
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\ProductMood;

use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Services\ServiceInterface;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_REST_Response;

/**
 * Class ProductMood
 */
class ProductMood implements ServiceInterface
{
	/**
	 * Slug of the wrapper term whose children are the moods.
	 */
	public const WRAPPER_SLUG = 'mood';

	/**
	 * Register all the hooks.
	 *
	 * @return void
	 */
	public function register(): void
	{
		// Fired for classic and block (Store API) checkout alike: both build
		// line items through WC_Checkout::create_order_line_items().
		\add_action('woocommerce_checkout_create_order_line_item', [$this, 'prefixLineItemName'], 10, 4);

		// Analytics reports, display only.
		\add_filter('woocommerce_rest_prepare_report_products', [$this, 'prefixProductsReportRow'], 10, 1);
		\add_filter('woocommerce_rest_prepare_report_orders', [$this, 'prefixOrdersReportRow'], 10, 1);
		\add_filter('woocommerce_leaderboards', [$this, 'prefixProductsLeaderboard'], 10, 1);
	}

	/**
	 * Top-level mood term name for a product ("Daytime"), or '' if none.
	 *
	 * Walks the product's product_cat assignments and returns the name of
	 * the first term that is a direct child of the `mood` wrapper term,
	 * walking up the parent chain so deeper sub-terms still resolve.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	public static function getName(int $productId): string
	{
		$wrapper = \get_term_by('slug', self::WRAPPER_SLUG, 'product_cat');
		if (!$wrapper || \is_wp_error($wrapper)) {
			return '';
		}
		$wrapperId = (int) $wrapper->term_id;

		$termIds = \wp_get_post_terms($productId, 'product_cat', ['fields' => 'ids']);
		if (\is_wp_error($termIds) || empty($termIds)) {
			return '';
		}

		foreach ($termIds as $termId) {
			$current = \get_term((int) $termId, 'product_cat');
			while ($current && !\is_wp_error($current)) {
				if ((int) $current->parent === $wrapperId) {
					return (string) $current->name;
				}
				if (0 === (int) $current->parent) {
					break;
				}
				$current = \get_term((int) $current->parent, 'product_cat');
			}
		}

		return '';
	}

	/**
	 * Mood as a two-word label ("Day Time"), or '' if none.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	public static function getLabel(int $productId): string
	{
		$name = self::getName($productId);

		if ($name === '') {
			return '';
		}

		// "Daytime" -> "Day Time"; any other "...time" term splits the same way.
		return \ucwords((string) \preg_replace('/(?<=\S)time$/i', ' time', $name));
	}

	/**
	 * A product name with the product's mood in front ("Day Time – Name").
	 *
	 * Returned unchanged when the product has no mood or the name already
	 * starts with it (a product whose title carries the mood itself).
	 *
	 * @param int $productId Product ID; a variation resolves to its parent,
	 *                       where moods are assigned.
	 * @param string $name Name to prefix.
	 *
	 * @return string
	 */
	public static function prefixName(int $productId, string $name): string
	{
		if ($productId <= 0 || $name === '') {
			return $name;
		}

		$product = \function_exists('wc_get_product') ? \wc_get_product($productId) : null;
		if ($product instanceof WC_Product && $product->get_parent_id()) {
			$productId = $product->get_parent_id();
		}

		$label = self::getLabel($productId);

		if ($label === '') {
			return $name;
		}

		$plain = \str_replace(' ', '', $label);

		if (\stripos($name, $label) === 0 || \stripos($name, $plain) === 0) {
			return $name;
		}

		/**
		 * Filters a mood-prefixed product name.
		 *
		 * @param string $prefixed Default "Day Time – Strawberry & Watermelon".
		 * @param string $label Mood label, e.g. "Day Time".
		 * @param string $name Original name.
		 * @param int $productId Product ID the mood came from.
		 */
		return (string) \apply_filters(
			'wc_product_mood_prefixed_name',
			\sprintf('%1$s – %2$s', $label, $name),
			$label,
			$name,
			$productId
		);
	}

	/**
	 * Prefix the product's mood to a new order line item's name.
	 *
	 * @param WC_Order_Item_Product $item Line item being created.
	 * @param string $cartItemKey Cart item key.
	 * @param array<string, mixed> $values Cart item data.
	 * @param WC_Order $order Order being created.
	 *
	 * @return void
	 */
	public function prefixLineItemName($item, $cartItemKey, $values, $order): void
	{
		if (!$item instanceof WC_Order_Item_Product) {
			return;
		}

		$item->set_name(self::prefixName((int) $item->get_product_id(), (string) $item->get_name()));
	}

	/**
	 * Analytics > Products: prefix each row's product name.
	 *
	 * @param WP_REST_Response $response Report row.
	 *
	 * @return WP_REST_Response
	 */
	public function prefixProductsReportRow($response)
	{
		if (!$response instanceof WP_REST_Response) {
			return $response;
		}

		$data = $response->get_data();

		if (isset($data['extended_info']['name'], $data['product_id'])) {
			$data['extended_info']['name'] = self::prefixName((int) $data['product_id'], (string) $data['extended_info']['name']);
			$response->set_data($data);
		}

		return $response;
	}

	/**
	 * Analytics > Orders: prefix the names in each order's product list.
	 *
	 * @param WP_REST_Response $response Report row.
	 *
	 * @return WP_REST_Response
	 */
	public function prefixOrdersReportRow($response)
	{
		if (!$response instanceof WP_REST_Response) {
			return $response;
		}

		$data = $response->get_data();

		if (empty($data['extended_info']['products']) || !\is_array($data['extended_info']['products'])) {
			return $response;
		}

		foreach ($data['extended_info']['products'] as $i => $product) {
			if (isset($product['id'], $product['name'])) {
				$data['extended_info']['products'][$i]['name'] = self::prefixName((int) $product['id'], (string) $product['name']);
			}
		}

		$response->set_data($data);

		return $response;
	}

	/**
	 * Analytics > Overview "Top products" leaderboard: prefix the names.
	 *
	 * Rows carry no product ID, only a link to the product's report
	 * (`...&products=123`), so the ID is read from that link.
	 *
	 * @param array<int, array<string, mixed>> $leaderboards Leaderboards.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function prefixProductsLeaderboard($leaderboards)
	{
		if (!\is_array($leaderboards)) {
			return $leaderboards;
		}

		foreach ($leaderboards as $b => $board) {
			if (($board['id'] ?? '') !== 'products' || empty($board['rows']) || !\is_array($board['rows'])) {
				continue;
			}

			foreach ($board['rows'] as $r => $row) {
				$cell = $row[0] ?? null;

				if (!\is_array($cell) || !isset($cell['value'], $cell['display'])) {
					continue;
				}

				if (!\preg_match('/[?&](?:amp;)?products=(\d+)/', (string) $cell['display'], $match)) {
					continue;
				}

				$name = (string) $cell['value'];
				$prefixed = self::prefixName((int) $match[1], $name);

				if ($prefixed === $name) {
					continue;
				}

				$leaderboards[$b]['rows'][$r][0]['value'] = $prefixed;
				$leaderboards[$b]['rows'][$r][0]['display'] = \str_replace('>' . $name . '<', '>' . \esc_html($prefixed) . '<', (string) $cell['display']);
			}
		}

		return $leaderboards;
	}
}
