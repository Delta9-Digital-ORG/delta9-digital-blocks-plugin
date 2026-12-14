<?php

/**
 * Template for the Single Product Block.
 *
 * Phase 3 — pulls the current product + its top-level product_cat siblings
 * from WooCommerce, reads brand-color + custom-field meta, then seeds the
 * Interactivity API state via wp_interactivity_state().
 *
 * @package Delta9DigitalBlocksPlugin
 */

if ( ! function_exists( 'wc_get_product' ) ) {
	return;
}

// Resolve the product from the queried object (the product this page is for),
// NOT get_the_ID(): this block re-renders inside sibling/flavor loops where the
// global loop post is a different product, and wp_interactivity_state() is
// last-write-wins — so a loop render would otherwise clobber the seed with the
// wrong product's flavors. get_queried_object_id() is stable across those loops.
$product = wc_get_product( get_queried_object_id() );
if ( ! $product instanceof \WC_Product ) {
	$product = wc_get_product( get_the_ID() );
}
if ( ! $product instanceof \WC_Product ) {
	return;
}

/**
 * Optional explicit sibling override from the block attribute. Empty array
 * (default) → use category-based discovery.
 *
 * @var int[] $explicit_ids
 */
$explicit_ids = $attributes['singleProductExplicitIds'] ?? [];

// Top-cat resolution, sibling discovery, and flavor building live in
// SingleProductData so the editor-preview REST route
// (SingleProductPreviewRoute) returns the exact same shape. Keys mirror
// the fixture shape from _mockups/single-product/app.js.
// Which copy fills the Description tab: the plain-text custom description
// field (default) or WooCommerce's native short description. Set per block
// instance from the editor sidebar.
$description_source = $attributes['singleProductDescriptionSource'] ?? 'description';

$state = \Delta9DigitalBlocksPlugin\SingleProduct\SingleProductData::getState( $product, $explicit_ids, $description_source );

if ( ! $state ) {
	return;
}

$flavors = $state['flavors'];
$active  = $state['active'];

/**
 * 3D product picker. The hero photo is swapped for a three.js model whose label
 * is re-printed per flavor (assets/index.js boots it from `data-can-3d`): a can
 * for drink lines, a stand-up pouch for gummies. Editors can turn it off per
 * block, and the filter lets another line opt in (or override the model)
 * without a code edit.
 */
$model_3d = in_array( $state['group'], [ 'thc-drinks', 'beverages' ], true ) ? 'can'
	: ( in_array( $state['group'], [ 'thc-gummies', 'gummies' ], true ) ? 'pouch' : '' );

$can_3d = (bool) ( $attributes['singleProductCan3d'] ?? true )
	&& (bool) apply_filters(
		'delta9_single_product_can_3d',
		'' !== $model_3d,
		$product,
		$state['group']
	);

// Only what the label needs — the full flavor state is already in the iAPI
// payload, but the 3D bundle is plain webpack JS and can't read the store.
$can_3d_config = $can_3d
	? [
		'model'    => '' !== $model_3d ? $model_3d : 'can',
		'activeId' => $active['id'],
		'flavors'  => array_map(
			static function ( $f ) {
				return [
					'id'          => $f['id'],
					'name'        => $f['name'],
					'lineName'    => $f['mood'],
					'cardBg'      => $f['cardBg'] ?: '#ffffff',
					'nameColor'   => $f['nameColor'] ?: '#117571',
					'ingredients' => wp_strip_all_tags( (string) $f['ingredients'] ),
					'labelImage'  => $f['labelImage'],
					'labelBackImage' => $f['labelBackImage'] ?? '',
				];
			},
			$flavors
		),
	]
	: null;

// Seed the Interactivity API state on the server. The view script reads it via
// `import { store } from '@wordpress/interactivity'` and shares the same
// namespace key ('delta9/singleProduct').
// Initial qty matches the first pack's quantity so the picker and the
// qty stepper start in sync. Falls back to 1 if the product has no packs.
$initial_qty = ! empty( $active['packOptions'][0]['quantity'] )
	? (int) $active['packOptions'][0]['quantity']
	: 1;

wp_interactivity_state(
	'delta9/singleProduct',
	[
		'activeId'       => $active['id'],
		'qty'            => $initial_qty,
		'tab'            => 'description',
		'packIndex'      => 0,
		'currencySymbol' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
		'flavors'        => $flavors,
	]
);

// Make sure the iAPI script module + import map are emitted on this page.
wp_enqueue_script_module( '@wordpress/interactivity' );

/**
 * Resolve the award badge list. Accepts a new `singleProductBadges` array
 * attribute of `[ [ 'url' => …, 'alt' => … ], … ]` and falls back to the
 * legacy single `singleProductBadgeUrl` / `singleProductBadgeAlt` pair.
 *
 * There is deliberately no default: awards are per product now, and most
 * products have not won one. A product with no badge set shows no badge —
 * printing the shipped SVG on all of them would claim an award every product
 * has not got.
 *
 * Rows with no image are dropped too, so a repeater row an editor added but
 * never filled prints nothing rather than a placeholder.
 */
$badge_alt = $attributes['singleProductBadgeAlt'] ?? __( 'Award badge', 'delta9-digital-blocks-plugin' );
$badge_url = $attributes['singleProductBadgeUrl'] ?? '';

$badges_attr = $attributes['singleProductBadges'] ?? [];
$badges = [];
if ( is_array( $badges_attr ) && ! empty( $badges_attr ) ) {
	foreach ( $badges_attr as $b ) {
		if ( ! is_array( $b ) || empty( $b['url'] ) ) {
			continue;
		}
		$badges[] = [
			'url' => (string) $b['url'],
			'alt' => (string) ( $b['alt'] ?? $badge_alt ),
		];
	}
} elseif ( $badge_url ) {
	$badges[] = [ 'url' => $badge_url, 'alt' => $badge_alt ];
}

$initial_style = sprintf(
	'--page-bg: %s; --page-contrast: %s; --name-color: %s;',
	esc_attr( $active['pageBg'] ?: '#fff' ),
	esc_attr( $active['pageContrast'] ?: '#117571' ),
	esc_attr( $active['nameColor'] ?: '#117571' )
);

// Whether a hex color is too pale to pair with white: Rec. 709 luma above ~70%.
// Null for anything that isn't a #rgb / #rrggbb hex.
//
// Closures rather than named functions: this template is included once per
// block instance, and a named declaration would fatal on the second render.
$yb_is_pale = static function ( $color ) {
	$hex = ltrim( (string) $color, '#' );

	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}

	if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
		return null;
	}

	$luma = (
		0.2126 * hexdec( substr( $hex, 0, 2 ) )
		+ 0.7152 * hexdec( substr( $hex, 2, 2 ) )
		+ 0.0722 * hexdec( substr( $hex, 4, 2 ) )
	) / 255;

	return $luma > 0.7;
};

// Picks the color a flavor card's label is printed in.
//
// The label sits on white, and some flavors pair a deep card background with a
// pale name color (Blood Orange Lime's #D3E5AD, Blackberry Lemon's #FFF450).
// Those read fine on the can but wash out completely on the white label, so for
// them the card background — the saturated half of the same brand pair — is
// used instead. The brand hexes stay untouched in product meta either way.
$yb_label_color = static function ( $name_color, $card_bg ) use ( $yb_is_pale ) {
	if ( true !== $yb_is_pale( $name_color ) ) {
		return $name_color;
	}

	return $card_bg ?: $name_color;
};

// Mood term name as printed on the can: "Daytime" → "Day time" (the band
// uppercases it). Any other "…time" term gets the same split.
$yb_mood_label = static function ( $mood ) {
	return preg_replace( '/(?<=\S)(time)$/i', ' $1', (string) $mood );
};

?>
<section
	class="yb-single-product alignfull<?php echo $can_3d ? ' yb-single-product--can3d' : ''; ?>"
	<?php if ( $can_3d ) : ?>
	data-can-3d="<?php echo esc_attr( wp_json_encode( $can_3d_config ) ); ?>"
	<?php endif; ?>
	data-wp-interactive="delta9/singleProduct"
	data-wp-init="callbacks.applyFlavorVars"
	data-wp-watch="callbacks.applyFlavorVars"
	style="<?php echo $initial_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — esc_attr applied inline above. ?>"
>

	<div class="yb-single-product__inner">

	<div class="yb-single-product__hero">

		<?php // The product group (top-level category slug) lets the styles tell cans from pouches. ?>
		<div class="yb-single-product__flavors" data-product-group="<?php echo esc_attr( $state['group'] ?? '' ); ?>">
			<?php
			foreach ( $flavors as $flavor ) :
				// Sold-out flavors stay visible but can't be picked: struck name,
				// faded, disabled, no click directive. Flavor cards carry no
				// status badges; the only band is the mood (Day/Night/Any Time).
				$yb_sold_out   = empty( $flavor['inStock'] );
				$yb_card_class = trim(
					( $flavor['id'] === $active['id'] ? 'is-active ' : '' ) .
					( $yb_sold_out ? 'is-sold-out' : '' )
				);
				$yb_name_color = $yb_label_color( $flavor['nameColor'] ?: '#117571', $flavor['cardBg'] );
				// The mood band continues the card background under the can. White
				// text where that background is deep enough; on a pale one (Kiwi
				// Strawberry's peach, Jasmine Lemon's cream) the flavor-name color,
				// the same pairing the can artwork prints.
				$yb_mood_ink = $yb_is_pale( $flavor['cardBg'] ?: '#ccc' ) ? $yb_name_color : '';
				?>
				<button
					type="button"
					class="yb-single-product__flavorCard <?php echo esc_attr( $yb_card_class ); ?>"
					data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'id' => $flavor['id'] ] ) ); ?>'
					<?php if ( $yb_sold_out ) : ?>
						disabled
						aria-disabled="true"
					<?php else : ?>
						data-wp-on--click="actions.selectFlavor"
					<?php endif; ?>
					style="--flavor-bg: <?php echo esc_attr( $flavor['cardBg'] ?: '#ccc' ); ?>; --flavor-name: <?php echo esc_attr( $yb_name_color ); ?>;<?php echo $yb_mood_ink ? ' --mood-ink: ' . esc_attr( $yb_mood_ink ) . ';' : ''; ?>"
				>
					<div class="yb-single-product__flavorCard__image">
						<img src="<?php echo esc_url( $flavor['cardImage'] ); ?>" alt="" />
					</div>
					<?php if ( ! empty( $flavor['mood'] ) ) : ?>
						<span class="yb-single-product__flavorCard__mood"><?php echo esc_html( $yb_mood_label( $flavor['mood'] ) ); ?></span>
					<?php endif; ?>
					<span class="yb-single-product__flavorCard__label">
						<?php echo esc_html( $flavor['cardLabel'] ); ?>
					</span>
				</button>
			<?php endforeach; ?>
		</div>

		<div class="yb-single-product__heroImage">
			<img
				data-wp-bind--src="state.activeFlavor.image"
				data-wp-bind--alt="state.activeFlavor.name"
				src="<?php echo esc_url( $active['image'] ); ?>"
				alt="<?php echo esc_attr( $active['name'] ); ?>"
			/>
			<?php if ( $can_3d ) : ?>
				<?php // The photo is held back for the can; without JS it is all there is. ?>
				<noscript><style>.yb-single-product--can3d .yb-single-product__heroImage img { opacity: 1; }</style></noscript>
			<?php endif; ?>
		</div>

		<div class="yb-single-product__panel">
			<div class="yb-single-product__tabs">
				<button
					type="button"
					class="is-active"
					data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'tab' => 'description' ] ) ); ?>'
					data-wp-on--click="actions.selectTab"
				><?php esc_html_e( 'Description', 'delta9-digital-blocks-plugin' ); ?></button>

				<button
					type="button"
					data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'tab' => 'benefits' ] ) ); ?>'
					data-wp-on--click="actions.selectTab"
				><?php esc_html_e( 'The Experience', 'delta9-digital-blocks-plugin' ); ?></button>

				<button
					type="button"
					data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'tab' => 'cannafacts' ] ) ); ?>'
					data-wp-on--click="actions.selectTab"
				><?php esc_html_e( 'Nutritional facts', 'delta9-digital-blocks-plugin' ); ?></button>
			</div>

			<div class="yb-single-product__panelCard">
				<?php
				// No heading in the panel — the tab button above already names
				// the section. Each tab's body is rendered on the server as
				// HTML (so its paragraphs, line breaks and lists survive —
				// data-wp-text used to flatten them to a run-on block) and is
				// shown or hidden by a `hidden` binding, the same pattern the
				// nutrition table below uses. Picking a flavor navigates to that
				// product's own page, so the copy is fixed for the life of the
				// page; only the tab toggle needs the Interactivity API.
				?>
				<div
					class="yb-single-product__panelCard__body"
					data-wp-bind--hidden="state.descriptionHidden"
				><?php echo wp_kses_post( (string) $active['description'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — wp_kses_post sanitises. ?></div>

				<div
					class="yb-single-product__panelCard__body"
					data-wp-bind--hidden="state.benefitsHidden"
					hidden
				><?php echo wp_kses_post( (string) $active['benefits'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — wp_kses_post sanitises. ?></div>

				<?php
				// The FDA panel is real markup, not part of the panel body.
				// Same renderer as the description row's nutrition card, so
				// the two copies of this grid can't drift apart.
				echo \Delta9DigitalBlocksPlugin\SingleProduct\NutritionFactsTable::render(
					$active['nutritionFacts'],
					'yb-single-product__nfTable',
					'data-wp-bind--hidden="state.nutritionHidden" hidden'
				); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — renderer escapes labels and values.
				?>
			</div>
		</div>

	</div>

	<div class="yb-single-product__purchase">
		<div class="yb-single-product__purchaseTop">
			<div class="yb-single-product__awards">
				<?php
				foreach ( $badges as $badge_index => $badge ) :
					// Badges are inlined rather than linked with <img> wherever
					// the source is a local SVG, because an <img> is an opaque
					// document: it cannot see --page-contrast, so the badge
					// would keep the colour it was drawn in while the rest of
					// the page retints per flavor. Inlined, the SCSS can repaint
					// its paths. Anything else (PNG/JPG, or a remote file) still
					// renders as an image.
					$badge_svg = '';
					$attachment_id = attachment_url_to_postid( $badge['url'] );

					if ( $attachment_id && 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
						$file = get_attached_file( $attachment_id );

						if ( $file && file_exists( $file ) ) {
							$badge_svg = $file;
						}
					}
					?>
					<?php if ( $badge_svg ) : ?>
						<div class="yb-single-product__award" role="img" aria-label="<?php echo esc_attr( $badge['alt'] ); ?>">
							<?php
							// Inline <svg> styles and ids are DOCUMENT-global, and every
							// Illustrator export uses the same generic names (.st0…stN,
							// id="clippath", id="Layer_1"). With several badges inlined on
							// one page they cross-contaminate: one badge's
							// `.st2 { clip-path: url(#clippath) }` was clipping another
							// badge's `.st2` letter group against the first badge's
							// 200×200 clip rect, wiping it out. Prefix every class token,
							// id, and id reference with a per-badge namespace so each
							// inlined SVG only sees its own definitions.
							$svg_markup = file_get_contents( $badge_svg ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents — local attachment file.
							$ns         = 'ybb' . (int) $badge_index . '-';

							// Class selectors in <style> blocks (.st0 → .ybbN-st0).
							$svg_markup = preg_replace( '/\.st(\d+)\b/', '.' . $ns . 'st$1', $svg_markup );
							// Class attributes (class="st0 st3" → class="ybbN-st0 ybbN-st3").
							$svg_markup = preg_replace_callback(
								'/class="([^"]*)"/',
								static function ( $m ) use ( $ns ) {
									return 'class="' . preg_replace( '/\bst(\d+)\b/', $ns . 'st$1', $m[1] ) . '"';
								},
								$svg_markup
							);
							// Ids and every way they get referenced.
							$svg_markup = preg_replace( '/\bid="([^"]+)"/', 'id="' . $ns . '$1"', $svg_markup );
							$svg_markup = preg_replace( '/url\(#([^)]+)\)/', 'url(#' . $ns . '$1)', $svg_markup );
							$svg_markup = preg_replace( '/(xlink:href|href)="#([^"]+)"/', '$1="#' . $ns . '$2"', $svg_markup );

							echo $svg_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — SVG is either shipped by the plugin or an uploaded attachment already sanitized by safe-svg.
							?>
						</div>
					<?php else : ?>
						<img class="yb-single-product__award" src="<?php echo esc_url( $badge['url'] ); ?>" alt="<?php echo esc_attr( $badge['alt'] ); ?>" />
					<?php endif; ?>
				<?php endforeach; ?>
			</div>

			<div class="yb-single-product__buyCard">
			<div class="yb-single-product__buyTop">
				<div>
					<?php
					// No reviews yet → no rating line. "(0 stars) • 0 reviews"
					// reads as a bad score rather than an empty one.
					if ( ! empty( $active['reviewCount'] ) ) :
						?>
					<div class="yb-single-product__stars">
						<span>
							<?php
							/* translators: 1: average star rating, 2: review count. */
							printf(
								esc_html__( '(%1$s stars) • %2$s reviews', 'delta9-digital-blocks-plugin' ),
								esc_html( (string) $active['starsAvg'] ),
								esc_html( (string) $active['reviewCount'] )
							);
							?>
						</span>
					</div>
					<?php endif; ?>
					<h2 data-wp-text="state.activeFlavor.name"><?php echo esc_html( $active['name'] ); ?></h2>
				</div>
				<div class="yb-single-product__price">
					<strong data-wp-text="state.displayPrice"><?php echo esc_html( $active['packOptions'][0]['priceHtml'] ?? $active['priceHtml'] ); ?></strong>
					<?php if ( $active['mood'] ) : ?>
						<span class="yb-single-product__mood"><?php echo esc_html( $active['mood'] ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php
			$has_packs   = ! empty( $active['packOptions'] );
			// A sold-out product keeps its page but can't be bought: no pack
			// picker or quantity, and the add-to-cart button is disabled.
			$is_sold_out = empty( $active['inStock'] );
			if ( $is_sold_out ) {
				$has_packs = false;
			}
			?>
			<div class="yb-single-product__sizePickerWrap" style="<?php echo $has_packs ? '' : 'display:none;'; ?>">
				<select
					class="yb-single-product__sizePicker"
					data-wp-on--change="actions.selectPack"
					aria-label="<?php esc_attr_e( 'Pack size', 'delta9-digital-blocks-plugin' ); ?>"
				>
					<?php if ( $has_packs ) : ?>
						<?php foreach ( $active['packOptions'] as $idx => $opt ) : ?>
							<option value="<?php echo (int) $idx; ?>"><?php echo esc_html( sprintf( '%s — %s', $opt['label'], $opt['priceHtml'] ) ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>
			<div class="yb-single-product__buyBottom">
				<?php if ( $is_sold_out ) : ?>
				<button type="button" class="yb-single-product__addToCart is-out-of-stock" disabled><?php echo esc_html( \Delta9DigitalBlocksPlugin\OutOfStock\OutOfStock::getLabel( (int) $active['id'] ) ); ?></button>
				<?php else : ?>
				<div class="yb-single-product__qty">
					<button type="button" data-wp-on--click="actions.decrementQty" aria-label="<?php esc_attr_e( 'Decrease quantity', 'delta9-digital-blocks-plugin' ); ?>">−</button>
					<input
						type="number"
						min="1"
						step="1"
						class="yb-single-product__qtyInput"
						data-wp-bind--value="state.qty"
						data-wp-on--input="actions.setQty"
						aria-label="<?php esc_attr_e( 'Quantity', 'delta9-digital-blocks-plugin' ); ?>"
						value="<?php echo (int) $initial_qty; ?>"
					/>
					<button type="button" data-wp-on--click="actions.incrementQty" aria-label="<?php esc_attr_e( 'Increase quantity', 'delta9-digital-blocks-plugin' ); ?>">+</button>
				</div>
				<button type="button" class="yb-single-product__addToCart" data-wp-on--click="actions.addToCart"><?php esc_html_e( 'Add To Cart', 'delta9-digital-blocks-plugin' ); ?></button>
				<?php endif; ?>
			</div>
		</div>
		</div><!-- /.yb-single-product__purchaseTop -->

		<?php
		// Same pill as the product grids, left-aligned above the script
		// wordmark. Bound to the active flavor so it swaps (or hides) with the
		// flavor picker; see state.heroBadge*. Text color follows the wordmark.
		$hero_badge = $active['badge'] ?? null;
		?>
		<span
			class="product-badge yb-single-product__badge"
			data-wp-bind--data-badge="state.heroBadgeSlug"
			data-wp-bind--hidden="!state.heroBadgeLabel"
			data-badge="<?php echo esc_attr( $hero_badge['slug'] ?? '' ); ?>"
			<?php echo $hero_badge ? '' : 'hidden'; ?>
		><span class="product-badge__label" data-wp-text="state.heroBadgeLabel"><?php echo esc_html( $hero_badge['label'] ?? '' ); ?></span></span>

		<div class="yb-single-product__wordmark" data-wp-text="state.wordmarkName"><?php
			// Matches the `wordmarkName` getter below so the server paint and
			// the hydrated value break identically. U+2060 is a word joiner:
			// zero-width, and it cancels the wrap opportunity a hyphen creates.
			echo esc_html( str_replace( '-', "-\u{2060}", $active['name'] ) );
		?></div>
	</div>

	</div><!-- /.yb-single-product__inner -->

</section>

<script type="module">
import { store, getContext } from '@wordpress/interactivity';

// Helpers used inside actions. Defined as module-scope functions so
// they can share access to the `state` proxy returned by store().
function rebuildSizePicker( root, flavor ) {
	const wrap = root.querySelector( '.yb-single-product__sizePickerWrap' );
	const select = root.querySelector( '.yb-single-product__sizePicker' );
	if ( ! wrap || ! select ) return;
	if ( ! flavor.packOptions || flavor.packOptions.length === 0 ) {
		wrap.style.display = 'none';
		select.innerHTML = '';
		return;
	}
	wrap.style.display = '';
	select.innerHTML = flavor.packOptions
		.map( ( p, i ) => '<option value="' + i + '">' + p.label + ' — ' + p.priceHtml + '</option>' )
		.join( '' );
	select.selectedIndex = 0;
}

function snapPackToQty( s ) {
	const f = s.activeFlavor;
	if ( ! f || ! f.packOptions || f.packOptions.length === 0 ) return;
	const idx = f.packOptions.findIndex( ( p ) => p.quantity === s.qty );
	if ( idx >= 0 ) {
		s.packIndex = idx;
		const sel = document.querySelector( '.yb-single-product__sizePicker' );
		if ( sel ) sel.selectedIndex = idx;
	}
}

// --- Cumulative "step" pricing (mirrors PackPricing.php on the server) ---
// Base per-unit price for units beyond the active tier: the single-unit
// (quantity === 1) tier price, else the smallest tier's implied per-unit.
function packBaseUnit( flavor ) {
	const opts = ( flavor?.packOptions ) || [];
	const one = opts.find( ( o ) => o.quantity === 1 );
	if ( one ) return one.price;
	const first = opts[ 0 ];
	return first?.quantity > 0 ? first.price / first.quantity : 0;
}

// Largest tier whose quantity is <= qty (order-independent).
function packActiveTier( flavor, qty ) {
	const opts = ( flavor?.packOptions ) || [];
	let active = null;
	for ( const o of opts ) {
		if ( o.quantity <= qty ) {
			if ( ! active || o.quantity > active.quantity ) {
				active = o;
			}
		}
	}
	return active;
}

// tier.price + remaining units at base; no tier → qty * base.
function computePackTotal( flavor, qty ) {
	const opts = ( flavor?.packOptions ) || [];
	if ( ! opts.length || qty < 1 ) return 0;
	const base = packBaseUnit( flavor );
	let total = 0;
	let remaining = qty;
	// Greedily stack the largest tier that fits, so the discount keeps applying
	// past the top tier (e.g. 15 = 48-pack + 12-pack); leftover below the
	// smallest tier bills at base.
	while ( remaining > 0 ) {
		const tier = packActiveTier( flavor, remaining );
		if ( ! tier ) { total += remaining * base; break; }
		total += tier.price;
		remaining -= tier.quantity;
	}
	return total;
}

const { state } = store( 'delta9/singleProduct', {
	state: {
		get activeFlavor() {
			return state.flavors.find( ( f ) => f.id === state.activeId );
		},
		// Hero badge follows the active flavor. Optional chaining, not a
		// logical-and chain: wptexturize entity-encodes that inside this
		// inline script.
		get heroBadgeSlug() {
			return state.activeFlavor?.badge?.slug || '';
		},
		get heroBadgeLabel() {
			return state.activeFlavor?.badge?.label || '';
		},
		get activePack() {
			const f = state.activeFlavor;
			if ( ! f || ! f.packOptions || f.packOptions.length === 0 ) return null;
			return f.packOptions[ state.packIndex ] || f.packOptions[ 0 ] || null;
		},
		// Name for the script wordmark, which wraps on spaces only. A hyphen
		// normally hands the browser a wrap opportunity, so "Sour-Lime" gets
		// split across lines. A word joiner after each hyphen removes that
		// opportunity — it is zero-width and needs no glyph, so the hyphen
		// still renders normally in the brand script face.
		get wordmarkName() {
			const f = state.activeFlavor;
			return f ? String( f.name ).replace( /-/g, '-\u2060' ) : '';
		},
		get displayPrice() {
			const f = state.activeFlavor;
			if ( f?.packOptions?.length ) {
				const sym = state.currencySymbol || '$';
				return sym + computePackTotal( f, state.qty ).toFixed( 2 );
			}
			return f ? f.priceHtml : '';
		},
		// External Product Gallery Slot block reads these via
		// data-wp-context='{"slotIndex":N}'. Empty string when the slot
		// index is past the active flavor's gallery length — the binding
		// will just clear the img and the figure renders empty.
		get slotImageSrc() {
			const ctx = getContext();
			const f = state.activeFlavor;
			const idx = ( typeof ctx?.slotIndex === 'number' ) ? ctx.slotIndex : 0;
			return ( f?.gallery?.[ idx ] ) ? f.gallery[ idx ].src : '';
		},
		get slotImageAlt() {
			const ctx = getContext();
			const f = state.activeFlavor;
			const idx = ( typeof ctx?.slotIndex === 'number' ) ? ctx.slotIndex : 0;
			return ( f?.gallery?.[ idx ] ) ? f.gallery[ idx ].alt : '';
		},
		// The Description and Benefits tabs are each a server-rendered HTML
		// block in the panel, shown or hidden by these bindings (same pattern
		// as the nutrition table), so the copy keeps its paragraphs, line
		// breaks and lists instead of being re-written as plain text.
		get descriptionHidden() {
			return state.tab !== 'description';
		},
		get benefitsHidden() {
			return state.tab !== 'benefits';
		},
		// Drives the `hidden` attribute on the server-rendered nutrition
		// panel, which only belongs to the "Nutritional facts" tab. Phrased
		// as "hidden" rather than "visible" so the binding needs no negation.
		get nutritionHidden() {
			return state.tab !== 'cannafacts';
		},
	},
	actions: {
		selectFlavor() {
			// Swap the flavor in place — no navigation, so the 3D model never
			// reloads. The whole buy panel (name, price, description, pack
			// picker, add-to-cart) is bound to state.activeFlavor, so setting
			// activeId re-renders it reactively; the 3D model just changes its
			// label texture. The URL is pushed (not reloaded) so the page stays
			// shareable and refresh lands on the shown flavor.
			const { id } = getContext();
			const f = state.flavors.find( ( x ) => x.id === id );
			if ( ! f || id === state.activeId ) return;
			// Out-of-stock cards render disabled with no click directive;
			// this guard is a backstop so they can never be picked.
			if ( f.inStock === false ) {
				return;
			}

			state.activeId = id;
			state.packIndex = 0;
			if ( f.packOptions?.[ 0 ] ) {
				state.qty = f.packOptions[ 0 ].quantity;
			}
			const root = document.querySelector( '.yb-single-product' );
			rebuildSizePicker( root, f );

			if ( f.permalink ) {
				window.history.pushState( { flavorId: id }, '', f.permalink );
			}

			// Spin + re-label the model's texture (resolves after the spin; we
			// don't need to wait for it). Harmless when there's no 3D model —
			// the poster image is bound to activeFlavor.image and updates too.
			root?.ybCan3d?.setFlavor( id );
		},
		selectPack( event ) {
			const idx = parseInt( event.target.value, 10 ) || 0;
			state.packIndex = idx;
			const f = state.activeFlavor;
			if ( f?.packOptions?.[ idx ] ) {
				state.qty = f.packOptions[ idx ].quantity;
			}
		},
		selectTab() {
			const { tab } = getContext();
			state.tab = tab;
			// Turn the 3D model to the part of the packaging this tab talks
			// about — where that is differs per model (can wrap vs pouch
			// back), so the scene owns the mapping.
			document.querySelector( '.yb-single-product' )?.ybCan3d?.turnToPanel( tab );
			document.querySelectorAll( '.yb-single-product__tabs button' ).forEach( ( b ) => {
				b.classList.remove( 'is-active' );
				const ctx = b.getAttribute( 'data-wp-context' );
				if ( ctx ) {
					try {
						if ( JSON.parse( ctx ).tab === tab ) b.classList.add( 'is-active' );
					} catch ( e ) {}
				}
			} );
		},
		incrementQty() {
			state.qty += 1;
			snapPackToQty( state );
		},
		decrementQty() {
			if ( state.qty > 1 ) {
				state.qty -= 1;
				snapPackToQty( state );
			}
		},
		setQty( event ) {
			let v = parseInt( event.target.value, 10 );
			if ( isNaN( v ) || v < 1 ) v = 1;
			state.qty = v;
			snapPackToQty( state );
		},
		*addToCart() {
			const flavor = state.activeFlavor;
			if ( ! flavor ) return;
			// Use the classic WC AJAX endpoint (form-encoded) so the
			// PackPricing service's `addPackCartItemData` hook — which
			// reads $_POST['pack_price' | 'pack_label' | 'pack_quantity']
			// — receives the pack data. Store API JSON bodies don't
			// populate $_POST so pack pricing would silently drop there.
			// Send the cumulative step total + active tier for the current
			// quantity. The server (PackPricing) recomputes the authoritative
			// price from product meta; pack_price presence is what engages the
			// pack-pricing hook, so it must be sent for any quantity.
			const tier = packActiveTier( flavor, state.qty );
			const total = computePackTotal( flavor, state.qty );
			const hasPacks = flavor.packOptions?.length;
			const body = new URLSearchParams();
			body.append( 'product_id', String( flavor.id ) );
			body.append( 'quantity', String( state.qty ) );
			if ( hasPacks ) {
				body.append( 'pack_price', String( total ) );
				body.append( 'pack_label', tier ? tier.label : '' );
				body.append( 'pack_quantity', String( state.qty ) );
			}
			const wcAjaxUrl = ( window.woocommerce_params?.wc_ajax_url )
				? window.woocommerce_params.wc_ajax_url.replace( '%%endpoint%%', 'add_to_cart' )
				: '/?wc-ajax=add_to_cart';
			try {
				const response = yield fetch( wcAjaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString(),
				} );
				if ( response.ok ) {
					document.body.dispatchEvent( new Event( 'wc_fragment_refresh' ) );
					document.dispatchEvent( new Event( 'wc-blocks_added_to_cart' ) );
				}
			} catch ( err ) { /* surfaced via Phase 4 verification */ }
		},
	},
	callbacks: {
		applyFlavorVars: () => {
			const f = state.activeFlavor;
			if ( ! f ) return;
			const root = document.querySelector( '.yb-single-product' );
			if ( ! root ) return;
			if ( f.pageBg ) root.style.setProperty( '--page-bg', f.pageBg );
			if ( f.pageContrast ) root.style.setProperty( '--page-contrast', f.pageContrast );
			if ( f.nameColor ) root.style.setProperty( '--name-color', f.nameColor );
			root.querySelectorAll( '.yb-single-product__flavorCard' ).forEach( ( card ) => {
				card.classList.remove( 'is-active' );
				const ctx = card.getAttribute( 'data-wp-context' );
				if ( ctx ) {
					try {
						if ( JSON.parse( ctx ).id === state.activeId ) {
							card.classList.add( 'is-active' );
						}
					} catch ( e ) {}
				}
			} );
		},
	},
} );

// Flavor selection pushes the URL without reloading, so back/forward would
// otherwise leave the page showing a flavor that doesn't match the address.
// Reload on popstate to resolve the URL to its real server-rendered product.
window.addEventListener( 'popstate', () => {
	window.location.reload();
} );

// Sticky buy card — pins to viewport top with `position: fixed` once the
// user scrolls past its initial position. Required because sticky CSS
// can't span past the block (the block is one child of <main> and `<main>`
// continues with related products/etc. below). A wrapper preserves the
// flex slot so the layout doesn't jump when the card pops out of flow.
( function setupStickyBuyCard() {
	const root = document.querySelector( '[data-wp-interactive="delta9/singleProduct"]' );
	if ( ! root ) return;
	const buyCard = root.querySelector( '.yb-single-product__buyCard' );
	if ( ! buyCard || ! buyCard.parentNode ) return;

	const wrap = document.createElement( 'div' );
	wrap.className = 'yb-single-product__buyCardWrap';
	buyCard.parentNode.insertBefore( wrap, buyCard );
	wrap.appendChild( buyCard );

	// Breathing room between whatever the card pins under and the card.
	const STICKY_GAP = 40;
	// The theme header is `position: sticky`, so the pinned card has to clear
	// its height or it slides underneath. Measured on each pass rather than
	// hardcoded, so a taller/shorter header per breakpoint stays correct.
	const siteHeader = document.querySelector( 'header.wp-block-template-part' );

	function stickyTop() {
		if ( ! siteHeader ) return STICKY_GAP;
		const position = window.getComputedStyle( siteHeader ).position;
		const pinsToViewport = position === 'sticky' ? true : position === 'fixed';
		if ( ! pinsToViewport ) return STICKY_GAP;
		return siteHeader.getBoundingClientRect().height + STICKY_GAP;
	}

	let cardW = 0;
	let cardH = 0;
	// The pinned card releases at the end of the description row, not the end
	// of the content. Products carry extra sections after that row now, and
	// measuring the whole post-content wrapper kept the card pinned through
	// all of them. Falls back to the wrapper when the row is absent.
	const detailsBlock = document.querySelector( '.product-page-description-nutrition-cana-facts-pattern' )
		|| document.querySelector( '.wp-block-post-content' );

	function measure() {
		// Briefly unpin to read the card's natural dimensions, then
		// stamp them onto the wrap so its slot survives the pin.
		const wasPinned = buyCard.classList.contains( 'is-pinned' );
		if ( wasPinned ) {
			buyCard.classList.remove( 'is-pinned' );
			buyCard.style.top = '';
			buyCard.style.right = '';
			buyCard.style.width = '';
		}
		cardW = buyCard.offsetWidth;
		cardH = buyCard.offsetHeight;
		wrap.style.width = cardW + 'px';
		wrap.style.height = cardH + 'px';
	}

	function apply() {
		const wrapRect = wrap.getBoundingClientRect();
		// The card rides the top of the viewport until its bottom would pass
		// the end of the product-details block. From there it parks on that
		// edge and scrolls off with the page instead of being released back
		// to its slot, which reads as the card vanishing.
		const stickTop = stickyTop();
		const detailsRect = detailsBlock ? detailsBlock.getBoundingClientRect() : null;
		const limitTop = detailsRect ? detailsRect.bottom - cardH : stickTop;
		if ( wrapRect.top < stickTop ) {
			const rightOffset = Math.max( 0, window.innerWidth - wrapRect.right );
			buyCard.classList.add( 'is-pinned' );
			buyCard.style.top = Math.min( stickTop, limitTop ) + 'px';
			buyCard.style.right = rightOffset + 'px';
			buyCard.style.width = cardW + 'px';
		} else {
			buyCard.classList.remove( 'is-pinned' );
			buyCard.style.top = '';
			buyCard.style.right = '';
			buyCard.style.width = '';
		}
	}

	let ticking = false;
	function onScroll() {
		if ( ! ticking ) {
			requestAnimationFrame( () => {
				apply();
				ticking = false;
			} );
			ticking = true;
		}
	}

	function onResize() {
		measure();
		apply();
	}

	measure();
	apply();
	window.addEventListener( 'scroll', onScroll, { passive: true } );
	window.addEventListener( 'resize', onResize );
} )();
</script>
