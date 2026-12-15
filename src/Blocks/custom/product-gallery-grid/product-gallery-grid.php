<?php

/**
 * Template for the Product Gallery Grid block.
 *
 * Renders the current product's WooCommerce gallery images (not the
 * featured image — that's the hero can) as a staggered two-column photo
 * grid that repeats every four images, so galleries of any length keep the
 * same look. Outputs nothing when the product has no gallery images, so
 * the pattern collapses gracefully.
 *
 * @package Delta9DigitalBlocksPlugin
 */

if ( ! function_exists( 'wc_get_product' ) ) {
	return;
}

$product = wc_get_product( get_the_ID() );
if ( ! $product instanceof \WC_Product ) {
	return;
}

$gallery_ids = array_map( 'intval', (array) $product->get_gallery_image_ids() );
$gallery_ids = array_values( array_filter( $gallery_ids ) );

if ( empty( $gallery_ids ) ) {
	return;
}

// 0 (the default) shows the whole gallery; a positive number caps it.
$max_images = (int) ( $attributes['productGalleryGridMaxImages'] ?? 0 );
if ( $max_images > 0 ) {
	$gallery_ids = array_slice( $gallery_ids, 0, $max_images );
}

$image_count = count( $gallery_ids );

// The grid's height depends on how many row bands the images fill, so the
// aspect ratio is worked out here and handed to the stylesheet. Each full
// group of four fills three bands (218/143/215, from Figma) with 32px gaps;
// a trailing group of one or two fills two bands, a group of three all three.
$band_heights = [ 218, 143, 215 ];
$remainder    = $image_count % 4;
$row_count    = intdiv( $image_count, 4 ) * 3 + ( 3 === $remainder ? 3 : ( $remainder ? 2 : 0 ) );
$grid_height  = 32 * ( $row_count - 1 );

for ( $row = 0; $row < $row_count; $row++ ) {
	$grid_height += $band_heights[ $row % 3 ];
}

?>
<div
	class="yb-product-gallery-grid"
	data-count="<?php echo (int) $image_count; ?>"
	style="--yb-product-gallery-grid-ratio: 670 / <?php echo (int) $grid_height; ?>;"
>
	<?php foreach ( $gallery_ids as $attachment_id ) : ?>
		<figure class="yb-product-gallery-grid__item">
			<?php
			echo wp_get_attachment_image(
				$attachment_id,
				'large',
				false,
				[
					'class'   => 'yb-product-gallery-grid__image',
					'loading' => 'lazy',
				]
			);
			?>
		</figure>
	<?php endforeach; ?>
</div>
