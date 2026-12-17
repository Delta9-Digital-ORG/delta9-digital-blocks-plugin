<?php

/**
 * Product mood: Day Time / Night Time / Any Time.
 *
 * A product's mood is the `product_cat` term sitting directly under the
 * `mood` wrapper term (Daytime / Nighttime / Anytime), reached by walking up
 * from any of its assigned categories.
 *
 * Besides the lookup used by the single-product block, this prefixes the
 * mood to every order line item as it's created at checkout ("Day Time –
 * Strawberry & Watermelon"). Several gummies share a flavor name, and the
 * line-item name is what order emails, the admin order screen and the
 * shipping/payment integrations read. Product titles on the storefront are
 * left alone. Orders placed before this existed keep their saved names.
 *
 * @package Delta9DigitalBlocksPlugin\ProductMood
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\ProductMood;

use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Services\ServiceInterface;
use WC_Order;
use WC_Order_Item_Product;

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
	 * Prefix the product's mood to a new order line item's name.
	 *
	 * Skipped when the product has no mood, or the name already starts with
	 * it (a product whose title carries the mood itself).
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

		// Parent product for variations: moods are assigned on the parent.
		$productId = $item->get_product_id();
		$label = $productId ? self::getLabel($productId) : '';
		$name = $item->get_name();

		if ($label === '' || $name === '') {
			return;
		}

		$plain = \str_replace(' ', '', $label);

		if (\stripos($name, $label) === 0 || \stripos($name, $plain) === 0) {
			return;
		}

		/**
		 * Filters the mood-prefixed order line item name.
		 *
		 * @param string $prefixed Default "Day Time – Strawberry & Watermelon".
		 * @param string $label Mood label, e.g. "Day Time".
		 * @param string $name Original line item name.
		 * @param WC_Order_Item_Product $item Line item.
		 */
		$prefixed = (string) \apply_filters(
			'wc_order_item_mood_prefixed_name',
			\sprintf('%1$s – %2$s', $label, $name),
			$label,
			$name,
			$item
		);

		$item->set_name($prefixed);
	}
}
