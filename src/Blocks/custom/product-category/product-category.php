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

$productCategorySlug = (Helpers::checkAttr('productCategorySlug', $attributes, $manifest))['value'];
$productCategoryBorder = Helpers::checkAttr('productCategoryBorder', $attributes, $manifest);
$productCategoryBorderThick = Helpers::checkAttr('productCategoryBorderThick', $attributes, $manifest);
$productCategoryFormat = (Helpers::checkAttr('productCategoryFormat', $attributes, $manifest))['value'];
$productCategoryDisplayGrandchildren = Helpers::checkAttr('productCategoryDisplayGrandchildren', $attributes, $manifest);
$productCategoryDisplayIcon = Helpers::checkAttr('productCategoryDisplayIcon', $attributes, $manifest);

global $product;

// No product in context (site editor preview, a pattern outside a product
// loop): print the empty container rather than another product's data.
if ($product instanceof \WC_Product) {
	$productID = $product->get_id();
} elseif (get_post_type() === 'product') {
	$productID = (int) get_the_ID();
} else {
	$productID = 0;
}

if($productCategoryBorder) {
	$blockClass .= " product-category-format-border";
}

if($productCategoryBorderThick) {
	$blockClass .= " product-category-format-border-thick";
}

if($productCategoryFormat == 'Stacked') {
	$blockClass .= " product-category-format-stacked";
} elseif($productCategoryFormat == 'Reverse Order') {
	$blockClass .= " product-category-format-reverse-order";
}

// One row per item: name, optional icon, child lines. The data set is the
// value picked in the block ("mood", "ingredients", "active-ingredients"…);
// where each one is stored is ProductFacts' business, not this template's.
$rows = $productID ? ProductFacts::rows($productID, (string) $productCategorySlug) : [];

echo '<div class="' . esc_attr($blockClass) . ' product-categories-container">';

foreach ($rows as $row) {
	if ($productCategorySlug === 'active-ingredient-label') {
		$class = strlen($row['name']) < 12
			? 'product-category-active-ingredient-label-small'
			: 'product-category-active-ingredient-label-large';
		?>
		<svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
			<circle cx="50" cy="50" r="50"/>
			<path id="circlePath" fill="none" stroke-width="none" stroke="none" d="
				M 15, 50
				a 5,5 0 1,1 70,0
				a 5,5 0 1,1 -70,0
			" />
			<text class="<?php echo esc_attr($class); ?>">
				<textPath id="textPath" href="#circlePath">
					<?php echo esc_html($row['name']) . '&nbsp;&nbsp;' . esc_html($row['name']); ?>
				</textPath>
			</text>
			<?php
			if ($productCategoryDisplayGrandchildren) {
				foreach ($row['children'] as $child) {
					// "5mg THC" prints on two centred lines.
					$parts = explode(' ', $child, 2);
					?>
					<text class="product-category-active-ingredient-label-inner-text" x="50%" y="42%">
						<?php echo esc_html($parts[0]); ?>
					</text>
					<text class="product-category-active-ingredient-label-inner-text" x="50%" y="58%">
						<?php echo esc_html($parts[1] ?? ''); ?>
					</text>
					<?php
				}
			}
			?>
		</svg>
		<?php
	} elseif ($productCategoryDisplayIcon) {
		// Icon read from disk, not over HTTP. An item with no icon yet still
		// prints its name.
		$iconPath = $row['iconId'] ? (string) get_attached_file($row['iconId']) : '';
		$icon = '';

		if ($iconPath !== '' && strtolower((string) pathinfo($iconPath, PATHINFO_EXTENSION)) === 'svg' && is_readable($iconPath)) {
			$icon = (string) file_get_contents($iconPath); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$icon = (string) preg_replace('/<\?xml[^>]*\?>/', '', $icon);
			$icon = (string) preg_replace('/<svg/', '<svg height="100" width="100"', $icon, 1);
		} elseif ($row['iconId']) {
			$icon = wp_get_attachment_image($row['iconId'], 'thumbnail', false, ['width' => 100, 'height' => 100]);
		}

		echo '<div class="product-category-container product-category-icon-container">';
			echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG uploaded through Safe SVG, or core image markup.
			echo '<div class="product-category-name">' . esc_html($row['name']) . '</div>';
		echo '</div>';
	} else {
		echo '<div class="product-category-container">';
			echo '<span class="product-category-name">' . esc_html($row['name']) . '</span>';

			if ($productCategoryDisplayGrandchildren) {
				foreach ($row['children'] as $child) {
					echo '<span class="product-category-subcategory">' . esc_html($child) . '</span>';
				}
			}

		echo '</div>';
	}
}

echo '</div>';
