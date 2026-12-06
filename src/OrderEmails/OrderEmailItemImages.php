<?php

/**
 * Product images in the admin order emails.
 *
 * The "New order" email (and the other emails WooCommerce sends to the store,
 * such as cancelled/failed order) is printed and used to pick orders. Several
 * products share a flavor name, so each line item now shows the product's
 * photo (the pouch/can, whose color tells Day / Night / Any Time apart) next
 * to its name. The mood itself is already in the line-item name; see
 * ProductMood::prefixLineItemName().
 *
 * WooCommerce supports item images in emails but leaves them off and renders
 * a 32px inline thumbnail when on; this turns them on for emails sent to the
 * admin and replaces the thumbnail with a larger, floated one. Customer emails
 * are unchanged, as are plain-text emails.
 *
 * @package Delta9DigitalBlocksPlugin\OrderEmails
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\OrderEmails;

use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Services\ServiceInterface;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Class OrderEmailItemImages
 */
class OrderEmailItemImages implements ServiceInterface
{
	/**
	 * Registered image size the email image is loaded from. Uncropped and
	 * about twice the display size, so it stays sharp on retina and in print.
	 */
	public const SOURCE_SIZE = 'medium';

	/**
	 * Largest width/height the image is shown at, in px.
	 */
	public const MAX_SIZE = 96;

	/**
	 * Register all the hooks.
	 *
	 * @return void
	 */
	public function register(): void
	{
		\add_filter('woocommerce_email_order_items_args', [$this, 'showImagesToAdmin']);
		\add_filter('woocommerce_order_item_thumbnail', [$this, 'renderThumbnail'], 10, 2);
	}

	/**
	 * Turn item images on in HTML emails sent to the admin.
	 *
	 * @param array<string, mixed> $args Arguments for the email-order-items template.
	 *
	 * @return array<string, mixed>
	 */
	public function showImagesToAdmin($args)
	{
		if (!\is_array($args) || empty($args['sent_to_admin']) || !empty($args['plain_text'])) {
			return $args;
		}

		$args['show_image'] = true;

		return $args;
	}

	/**
	 * Replace WooCommerce's 32px email thumbnail with a larger, floated image.
	 *
	 * Only runs where item images are on, which is the admin emails (see
	 * showImagesToAdmin()). Falls back to WooCommerce's own markup when the
	 * product or its image is gone.
	 *
	 * @param string $image Thumbnail HTML from WooCommerce.
	 * @param mixed $item Order item being displayed.
	 *
	 * @return string
	 */
	public function renderThumbnail($image, $item): string
	{
		$image = (string) $image;

		if (!$item instanceof WC_Order_Item_Product) {
			return $image;
		}

		$product = $item->get_product();
		if (!$product instanceof WC_Product) {
			return $image;
		}

		$imageId = (int) $product->get_image_id();

		// Variations without their own image use the parent product's.
		if (!$imageId && $product->get_parent_id()) {
			$parent = \wc_get_product($product->get_parent_id());
			$imageId = $parent instanceof WC_Product ? (int) $parent->get_image_id() : 0;
		}

		$src = $imageId ? \wp_get_attachment_image_src($imageId, self::SOURCE_SIZE) : false;
		if (!$src || empty($src[1]) || empty($src[2])) {
			return $image;
		}

		[$width, $height] = \wp_constrain_dimensions((int) $src[1], (int) $src[2], self::MAX_SIZE, self::MAX_SIZE);

		return \sprintf(
			'<img src="%1$s" alt="%2$s" width="%3$d" height="%4$d" style="float: left; width: %3$dpx; height: %4$dpx; margin: 0 12px 0 0;" />',
			\esc_url($src[0]),
			\esc_attr($product->get_name()),
			$width,
			$height
		);
	}
}
