<?php

/**
 * Template for the Product Category Block.
 *
 * @package Delta9DigitalBlocksPlugin
 */

use Delta9DigitalBlocksPlugin\ProductData\ProductFacts;
use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Helpers\Helpers;


$manifest = Helpers::getManifestByDir(__DIR__);

$unique = Helpers::getUnique();

$componentClass = $manifest['componentClass'] ?? '';
$additionalClass = $attributes['additionalClass'] ?? '';
$blockClass = $attributes['blockClass'] ?? '';
$selectorClass = $attributes['selectorClass'] ?? $componentClass;

$productCategoryListSlug = (Helpers::checkAttr('productCategoryListSlug', $attributes, $manifest))['value'];
$productCategoryListFormat = (Helpers::checkAttr('productCategoryListFormat', $attributes, $manifest))['value'];

global $product;

if ( $product instanceof \WC_Product ) {
	$productID = $product->get_id();
} elseif ( ( $queriedID = get_queried_object_id() ) && get_post_type( $queriedID ) === 'product' ) {
	$productID = $queriedID;
} else {
	$productID = get_post_type() === 'product' ? (int) get_the_ID() : 0;
}

if($productCategoryListFormat == 'Stacked') {
	$blockClass .= " product-category-format-stacked";
} elseif($productCategoryListFormat == 'Reverse Order') {
	$blockClass .= " product-category-format-reverse-order";
}

$rows = $productID ? ProductFacts::rows($productID, (string) $productCategoryListSlug) : [];

echo '<div class="' . esc_attr($blockClass) . ' product-category-list-custom-container">';

foreach ($rows as $row) {
	// An ingredient with no benefit lines would print a bare heading. It is
	// still named in Other Ingredients and on the card, so skip it here.
	if ($productCategoryListSlug === 'ingredients' && empty($row['children'])) {
		continue;
	}

	if ($productCategoryListFormat === 'List') {
		echo '<div class="product-category-list-custom-list">';
		echo '<span class="product-category-list-custom-category">' . esc_html($row['name']) . '</span>';

		if (!empty($row['children'])) {
			echo '<ul>';

			foreach ($row['children'] as $child) {
				echo '<li class="product-category-list-custom-subcategory">' . esc_html($child) . '</li>';
			}

			echo '</ul>';
		}

		echo '</div>';
	} elseif ($productCategoryListFormat === 'Nutrition Facts') {
		echo '<div class="product-category-list-custom-nutrition-facts">';
		echo '<span class="product-category-list-custom-category">' . esc_html($row['name']) . '</span>';

		foreach ($row['children'] as $child) {
			echo '<span class="product-category-list-custom-subcategory">' . esc_html($child) . '</span>';
		}

		echo '</div>';
	}
}

echo '</div>';

?>
