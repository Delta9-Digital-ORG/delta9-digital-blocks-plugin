<?php

/**
 * Template for the Product Ingredients Block.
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

$productIngredientsDisplay = (Helpers::checkAttr('productIngredientsDisplay', $attributes, $manifest))['value'];
$productIngredientsBorder = Helpers::checkAttr('productIngredientsBorder', $attributes, $manifest);
$productIngredientsBorderThick = Helpers::checkAttr('productIngredientsBorderThick', $attributes, $manifest);
$productIngredientsFormat = (Helpers::checkAttr('productIngredientsFormat', $attributes, $manifest))['value'];

if($productIngredientsBorder) {
	$blockClass .= " product-ingredients-format-border";
}

if($productIngredientsBorderThick) {
	$blockClass .= " product-ingredients-format-border-thick";
}

if($productIngredientsFormat == 'Stacked') {
	$blockClass .= " product-ingredients-format-stacked";
} elseif($productIngredientsFormat == 'Reverse Order') {
	$blockClass .= " product-ingredients-format-reverse-order";
}

global $product;

// If no product context (e.g. in site editor template preview), render default placeholder content.
if(!isset($product) || !is_object($product) || !method_exists($product, 'get_id')) {
	echo '<div class="' . esc_attr($blockClass) . '">';
	$defaults = array('Body Wellness', 'Uplifting', 'Sleep Support', 'Soothe Discomfort');
	foreach($defaults as $default) {
		echo '<div class="product-ingredients-container">';
			echo '<span class="product-ingredients-name"><strong>' . esc_html($default) . '</strong></span>';
		echo '</div>';
	}
	echo '</div>';
	return;
}

$productID = (int) $product->get_id();

// What the block prints depends on its "Ingredient Text" setting:
// - ingredients:  the names of the product's ingredients.
// - all-benefits: every benefit line of its ingredients and cannabinoids.
// - anything else ("top-benefits", "top-product-benefits", "Nutrition
//   Facts"): the card chips — the product's own list when one is typed on
//   the product, otherwise its ticked feelings, four at most.
switch ($productIngredientsDisplay) {
	case 'ingredients':
		$productIngredientsText = array_column(ProductFacts::rows($productID, 'ingredients'), 'name');
		break;

	case 'all-benefits':
		$productIngredientsText = array();

		foreach (array_merge(ProductFacts::rows($productID, 'ingredients'), ProductFacts::rows($productID, 'cana-facts')) as $row) {
			foreach ($row['children'] as $line) {
				$productIngredientsText[strtolower($line)] = $line;
			}
		}

		$productIngredientsText = array_values($productIngredientsText);
		break;

	default:
		$productIngredientsText = ProductFacts::chips($productID, 4);
		break;
}

if(!empty($productIngredientsText)) {
	echo '<div class="' . esc_attr($blockClass) . '">';

	foreach($productIngredientsText as $ingredientText) {
		if(!empty(trim($ingredientText))) {
			echo '<div class="product-ingredients-container">';
				echo '<span class="product-ingredients-name"><strong>' . esc_html($ingredientText) . '</strong></span>';
			echo '</div>';
		}
	}

	echo '</div>';
}
?>
