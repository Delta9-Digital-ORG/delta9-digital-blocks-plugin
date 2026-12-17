<?php

/**
 * Product data structure: where each product fact is stored and edited.
 *
 * - Taxonomies for things shared between products: mood, ingredient, claim,
 *   and cannabinoid strength (written by code, never ticked).
 * - A "Product details" tab on the product edit screen for things that
 *   belong to one product: colours, type line, card label, dose rows.
 * - Icon / benefit-line fields on the term screens, so they are typed once.
 *
 * Reads go through ProductFacts.
 *
 * @package Delta9DigitalBlocksPlugin\ProductData
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\ProductData;

use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Services\ServiceInterface;
use WC_Product;
use WP_Term;

/**
 * Class ProductData
 */
class ProductData implements ServiceInterface
{
	/**
	 * Action the panel fires so other code (the theme's label and nutrition
	 * fields) can print its fields inside the same tab.
	 */
	public const PANEL_ACTION = 'wc_product_details_panel_fields';

	/**
	 * Register all the hooks.
	 *
	 * @return void
	 */
	public function register(): void
	{
		// Before WooCommerce registers product_cat (init 5): the mood and
		// strength archives keep their /product-category/… addresses, so
		// their rewrite rules must sit ahead of the product_cat catch-all.
		\add_action('init', [self::class, 'registerTaxonomies'], 4);
		\add_action('init', [$this, 'registerMeta'], 6);

		// Product edit screen.
		\add_filter('woocommerce_product_data_tabs', [$this, 'addTab']);
		\add_action('woocommerce_product_data_panels', [$this, 'renderPanel']);
		\add_action('woocommerce_admin_process_product_object', [$this, 'savePanel'], 20);
		\add_action('admin_enqueue_scripts', [$this, 'enqueueAdmin']);

		// Term screens.
		foreach ([ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CANNABINOID, ProductFacts::TAX_CLAIM] as $taxonomy) {
			\add_action("{$taxonomy}_add_form_fields", [$this, 'renderTermFieldsAdd']);
			\add_action("{$taxonomy}_edit_form_fields", [$this, 'renderTermFieldsEdit']);
			\add_action("created_{$taxonomy}", [$this, 'saveTermFields']);
			\add_action("edited_{$taxonomy}", [$this, 'saveTermFields']);
		}

		// A ticked feeling brings its mood with it.
		\add_action('set_object_terms', [$this, 'addParentMoods'], 10, 4);

		// Products -> Duplicate copies categories and tags only.
		\add_action('woocommerce_product_duplicate', [$this, 'copyTerms'], 10, 2);

		// Moods and strengths can be dragged into order on their term screens
		// (WooCommerce's own term ordering). Menus and card chips follow it.
		\add_filter('woocommerce_sortable_taxonomies', [$this, 'sortableTaxonomies']);
		\add_action('pre_get_terms', [$this, 'orderTerms'], 9);

		// Term lists (menus) print a strength with its cannabinoid: "5mg THC".
		\add_filter('list_cats', [$this, 'strengthListName'], 10, 2);

		// Front end: each product's colours as CSS variables.
		\add_action('wp_head', [$this, 'printColors'], 20);
	}

	/**
	 * Name of a strength in a term list: the amount plus its cannabinoid.
	 *
	 * @param string $name Term name as it would print.
	 * @param WP_Term|null $term Term being listed.
	 *
	 * @return string
	 */
	public function strengthListName($name, $term = null)
	{
		if (!($term instanceof WP_Term) || $term->taxonomy !== ProductFacts::TAX_CANNABINOID || !$term->parent) {
			return $name;
		}

		$parent = \get_term($term->parent, ProductFacts::TAX_CANNABINOID);

		return $parent instanceof WP_Term ? $name . ' ' . \esc_attr($parent->name) : $name;
	}

	/**
	 * Let WooCommerce offer drag-and-drop ordering for moods and strengths.
	 *
	 * @param array<int, string> $taxonomies Sortable taxonomies.
	 *
	 * @return array<int, string>
	 */
	public function sortableTaxonomies(array $taxonomies): array
	{
		return \array_values(\array_unique(\array_merge($taxonomies, [ProductFacts::TAX_MOOD, ProductFacts::TAX_CANNABINOID, ProductFacts::TAX_CLAIM])));
	}

	/**
	 * List moods, strengths and claims in their dragged order wherever a list asks
	 * for plain alphabetical order (menus, the editor panel).
	 *
	 * Runs just before WooCommerce's own handler on the same hook, which
	 * turns "menu_order" into a sort on the saved drag order and still lists
	 * terms that were never dragged.
	 *
	 * @param \WP_Term_Query $query Term query about to run.
	 *
	 * @return void
	 */
	public function orderTerms($query): void
	{
		$args = &$query->query_vars;
		$taxonomies = \array_values(\array_filter((array) ($args['taxonomy'] ?? [])));

		if (
			\count($taxonomies) === 1
			&& \in_array($taxonomies[0], [ProductFacts::TAX_MOOD, ProductFacts::TAX_CANNABINOID, ProductFacts::TAX_CLAIM], true)
			&& ($args['orderby'] ?? '') === 'name'
			&& ($args['fields'] ?? '') !== 'count'
			&& \function_exists('wc_change_pre_get_terms')
		) {
			$args['orderby'] = 'menu_order';
			$args['order'] = 'ASC';
		}
	}

	/**
	 * Register the four taxonomies.
	 *
	 * Static so a WP-CLI migration can call it: services do not load there.
	 *
	 * @return void
	 */
	public static function registerTaxonomies(): void
	{
		$domain = 'delta9-digital-blocks-plugin';

		$shared = [
			'show_ui' => true,
			'show_in_menu' => true,
			'show_in_rest' => true,
			'show_tagcloud' => false,
			'show_in_quick_edit' => false,
			// Checklist with "Add new" in the editor sidebar, not a tag box.
			'hierarchical' => true,
		];

		\register_taxonomy(ProductFacts::TAX_MOOD, ['product'], $shared + [
			'labels' => self::labels(\__('Moods', $domain), \__('Mood', $domain)),
			'description' => \__('When the product is for (Daytime, Nighttime, Anytime) and the feelings under it. Tick the feelings; the mood itself follows.', $domain),
			'public' => true,
			'show_in_nav_menus' => true,
			'show_admin_column' => true,
			'rewrite' => ['slug' => 'product-category/mood', 'with_front' => false, 'hierarchical' => true],
		]);

		\register_taxonomy(ProductFacts::TAX_CANNABINOID, ['product'], [
			'labels' => self::labels(\__('Strengths', $domain), \__('Strength', $domain)),
			'description' => \__('Cannabinoid and dose (THC › 5mg). Written automatically from the Active ingredients rows on each product. Edit a cannabinoid here only to change its benefit lines.', $domain),
			'public' => true,
			'show_in_nav_menus' => true,
			'show_admin_column' => false,
			// No panel on the product: these terms are set by code on save.
			'show_in_rest' => false,
			'meta_box_cb' => false,
			'rewrite' => ['slug' => 'product-category/active-ingredients', 'with_front' => false, 'hierarchical' => true],
		] + $shared);

		\register_taxonomy(ProductFacts::TAX_INGREDIENT, ['product'], $shared + [
			'labels' => self::labels(\__('Ingredients', $domain), \__('Ingredient', $domain)),
			'description' => \__('Functional ingredients (Reishi, Maca…). Each has an icon and benefit lines, set once here.', $domain),
			'public' => false,
			'publicly_queryable' => false,
			'show_in_nav_menus' => false,
			'show_admin_column' => false,
			'rewrite' => false,
		]);

		\register_taxonomy(ProductFacts::TAX_CLAIM, ['product'], $shared + [
			'labels' => self::labels(\__('Claims', $domain), \__('Claim', $domain)),
			'description' => \__('Claims shown as icons on the product page (Grown in Minnesota, Gluten Free…). Each has an icon, set once here.', $domain),
			'public' => false,
			'publicly_queryable' => false,
			'show_in_nav_menus' => false,
			'show_admin_column' => false,
			'rewrite' => false,
		]);
	}

	/**
	 * Taxonomy labels from a plural and a singular name.
	 *
	 * @param string $plural Plural name.
	 * @param string $singular Singular name.
	 *
	 * @return array<string, string>
	 */
	private static function labels(string $plural, string $singular): array
	{
		return [
			'name' => $plural,
			'singular_name' => $singular,
			'menu_name' => $plural,
			/* translators: %s: plural taxonomy name. */
			'all_items' => \sprintf(\__('All %s', 'delta9-digital-blocks-plugin'), $plural),
			/* translators: %s: singular taxonomy name. */
			'edit_item' => \sprintf(\__('Edit %s', 'delta9-digital-blocks-plugin'), $singular),
			/* translators: %s: singular taxonomy name. */
			'update_item' => \sprintf(\__('Update %s', 'delta9-digital-blocks-plugin'), $singular),
			/* translators: %s: singular taxonomy name. */
			'add_new_item' => \sprintf(\__('Add New %s', 'delta9-digital-blocks-plugin'), $singular),
			/* translators: %s: singular taxonomy name. */
			'new_item_name' => \sprintf(\__('New %s Name', 'delta9-digital-blocks-plugin'), $singular),
			/* translators: %s: singular taxonomy name. */
			'parent_item' => \sprintf(\__('Parent %s', 'delta9-digital-blocks-plugin'), $singular),
			/* translators: %s: plural taxonomy name. */
			'search_items' => \sprintf(\__('Search %s', 'delta9-digital-blocks-plugin'), $plural),
			/* translators: %s: plural taxonomy name. */
			'back_to_items' => \sprintf(\__('← Back to %s', 'delta9-digital-blocks-plugin'), $plural),
		];
	}

	/**
	 * Register the product and term meta this structure adds.
	 *
	 * @return void
	 */
	public function registerMeta(): void
	{
		$string = ['type' => 'string', 'single' => true, 'show_in_rest' => false];

		foreach ([ProductFacts::META_ACTIVE, ProductFacts::META_BASIS, ProductFacts::META_TYPE_LINE] as $key) {
			\register_post_meta('product', $key, $string);
		}

		foreach ([ProductFacts::META_CARD_BG, ProductFacts::META_ACCENT] as $key) {
			\register_post_meta('product', $key, $string + ['sanitize_callback' => 'sanitize_hex_color']);
		}

		foreach ([ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CANNABINOID] as $taxonomy) {
			\register_term_meta($taxonomy, ProductFacts::TERM_BENEFITS, $string + ['sanitize_callback' => 'sanitize_textarea_field']);
		}

		\register_term_meta(ProductFacts::TAX_INGREDIENT, ProductFacts::TERM_ADDS_CLAIM, $string + ['sanitize_callback' => 'sanitize_title']);

		foreach ([ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CLAIM] as $taxonomy) {
			\register_term_meta($taxonomy, ProductFacts::TERM_ICON, ['type' => 'integer', 'single' => true, 'show_in_rest' => false, 'sanitize_callback' => 'absint']);
		}
	}

	/**
	 * Add the "Product details" tab, first in the product data box.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function addTab(array $tabs): array
	{
		$tabs['wc_product_details'] = [
			'label' => \__('Product details', 'delta9-digital-blocks-plugin'),
			'target' => 'wc_product_details_panel',
			'class' => [],
			'priority' => 5,
		];

		return $tabs;
	}

	/**
	 * Brand colour swatches offered in the pickers: the theme's package pairs.
	 *
	 * @return string[] Hex colours.
	 */
	private static function swatches(): array
	{
		$colors = [];

		foreach ((array) \wp_get_global_settings(['color', 'palette', 'theme']) as $color) {
			if (isset($color['slug'], $color['color']) && \str_starts_with((string) $color['slug'], 'package-')) {
				$colors[] = (string) $color['color'];
			}
		}

		return \array_values(\array_unique($colors));
	}

	/**
	 * Render the tab's panel.
	 *
	 * @return void
	 */
	public function renderPanel(): void
	{
		global $post;

		$id = (int) ($post->ID ?? 0);
		$rows = ProductFacts::activeIngredients($id);
		$names = self::knownCannabinoids();
		?>
		<div id="wc_product_details_panel" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field"><strong><?php \esc_html_e('Colours', 'delta9-digital-blocks-plugin'); ?></strong><br />
				<span class="description"><?php \esc_html_e('Used on the product card, the product page and the flavor picker. Pick a brand swatch or any other colour.', 'delta9-digital-blocks-plugin'); ?></span></p>
				<?php
				\woocommerce_wp_text_input([
					'id' => ProductFacts::META_CARD_BG,
					'label' => \__('Package colour', 'delta9-digital-blocks-plugin'),
					'class' => 'wc-product-color',
					'desc_tip' => true,
					'description' => \__('Background of the card and the product page.', 'delta9-digital-blocks-plugin'),
				]);
				\woocommerce_wp_text_input([
					'id' => ProductFacts::META_ACCENT,
					'label' => \__('Accent colour', 'delta9-digital-blocks-plugin'),
					'class' => 'wc-product-color',
					'desc_tip' => true,
					'description' => \__('Text, icons and outlines drawn on the package colour.', 'delta9-digital-blocks-plugin'),
				]);
				?>
			</div>

			<div class="options_group">
				<?php
				\woocommerce_wp_text_input([
					'id' => ProductFacts::META_TYPE_LINE,
					'label' => \__('Type line', 'delta9-digital-blocks-plugin'),
					'placeholder' => \__('e.g. Sparkling Water', 'delta9-digital-blocks-plugin'),
					'desc_tip' => true,
					'description' => \__('Short line under the product name on the card.', 'delta9-digital-blocks-plugin'),
				]);
				\woocommerce_wp_text_input([
					'id' => ProductFacts::META_CARD_LABEL,
					'label' => \__('Flavor picker label', 'delta9-digital-blocks-plugin'),
					'placeholder' => \__('Leave empty to use the product name', 'delta9-digital-blocks-plugin'),
					'desc_tip' => true,
					'description' => \__('Name on this product\'s card in the flavor picker on product pages. Use it when two products share a name.', 'delta9-digital-blocks-plugin'),
				]);
				?>
			</div>

			<div class="options_group">
				<p class="form-field"><strong><?php \esc_html_e('Active ingredients', 'delta9-digital-blocks-plugin'); ?></strong><br />
				<span class="description"><?php \esc_html_e('One row per cannabinoid, as printed on the label. These rows fill the round badge, the dose line on the card, the Cana Facts list and the strength pages in the menu.', 'delta9-digital-blocks-plugin'); ?></span></p>

				<?php
				\woocommerce_wp_select([
					'id' => ProductFacts::META_BASIS,
					'label' => \__('Amounts are', 'delta9-digital-blocks-plugin'),
					'value' => ProductFacts::doseBasis($id),
					'options' => [
						ProductFacts::BASIS_SERVING => \__('Per serving', 'delta9-digital-blocks-plugin'),
						ProductFacts::BASIS_CONTAINER => \__('Per container', 'delta9-digital-blocks-plugin'),
					],
					'desc_tip' => true,
					'description' => \__('Wording around the round badge on the card.', 'delta9-digital-blocks-plugin'),
				]);
				?>

				<div class="form-field" style="padding: 5px 12px 5px 162px;">
					<table class="widefat" id="wc-product-active-table" style="max-width: 420px;">
						<thead>
							<tr>
								<th><?php \esc_html_e('Cannabinoid', 'delta9-digital-blocks-plugin'); ?></th>
								<th><?php \esc_html_e('Amount', 'delta9-digital-blocks-plugin'); ?></th>
								<th style="width: 40px;"></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($rows as $index => $row) : ?>
								<tr>
									<td><input type="text" list="wc-product-cannabinoids" name="wc_product_active[<?php echo \esc_attr((string) $index); ?>][name]" value="<?php echo \esc_attr($row['name']); ?>" placeholder="THC" style="width: 100%;" /></td>
									<td><input type="text" name="wc_product_active[<?php echo \esc_attr((string) $index); ?>][amount]" value="<?php echo \esc_attr($row['amount']); ?>" placeholder="5mg" style="width: 100%;" /></td>
									<td><button type="button" class="button wc-product-active-remove" aria-label="<?php \esc_attr_e('Remove row', 'delta9-digital-blocks-plugin'); ?>">&times;</button></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<datalist id="wc-product-cannabinoids">
						<?php foreach ($names as $name) : ?>
							<option value="<?php echo \esc_attr($name); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<p><button type="button" class="button" id="wc-product-active-add"><?php \esc_html_e('+ Add ingredient', 'delta9-digital-blocks-plugin'); ?></button></p>
					<input type="hidden" name="wc_product_active_present" value="1" />
				</div>
			</div>

			<?php
			/**
			 * Fires inside the Product details tab, after the built-in fields.
			 * Print `options_group` blocks here to keep product fields together.
			 */
			\do_action(self::PANEL_ACTION);
			?>
		</div>
		<?php
	}

	/**
	 * Cannabinoid names already in use, offered as suggestions.
	 *
	 * @return string[]
	 */
	private static function knownCannabinoids(): array
	{
		$terms = \get_terms(['taxonomy' => ProductFacts::TAX_CANNABINOID, 'parent' => 0, 'hide_empty' => false, 'fields' => 'names']);
		$names = \is_array($terms) ? $terms : [];

		return \array_values(\array_unique(\array_merge($names, ['THC', 'CBD', 'CBG', 'CBN'])));
	}

	/**
	 * Save the tab's fields.
	 *
	 * @param WC_Product $product Product being saved.
	 *
	 * @return void
	 */
	public function savePanel($product): void
	{
		if (!$product instanceof WC_Product) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified its meta box nonce before firing this action.
		foreach ([ProductFacts::META_CARD_BG, ProductFacts::META_ACCENT] as $key) {
			if (isset($_POST[$key])) {
				$product->update_meta_data($key, (string) \sanitize_hex_color(\sanitize_text_field(\wp_unslash($_POST[$key]))));
			}
		}

		foreach ([ProductFacts::META_TYPE_LINE, ProductFacts::META_CARD_LABEL] as $key) {
			if (isset($_POST[$key])) {
				$product->update_meta_data($key, \sanitize_text_field(\wp_unslash($_POST[$key])));
			}
		}

		if (isset($_POST[ProductFacts::META_BASIS])) {
			$basis = \sanitize_key(\wp_unslash($_POST[ProductFacts::META_BASIS]));
			$product->update_meta_data(
				ProductFacts::META_BASIS,
				$basis === ProductFacts::BASIS_CONTAINER ? ProductFacts::BASIS_CONTAINER : ProductFacts::BASIS_SERVING
			);
		}

		// The hidden marker tells an empty table (all rows removed) apart
		// from a save that never rendered the panel.
		if (isset($_POST['wc_product_active_present'])) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
			$raw = isset($_POST['wc_product_active']) ? (array) \wp_unslash($_POST['wc_product_active']) : [];
			$rows = [];

			foreach ($raw as $row) {
				$name = \sanitize_text_field((string) ($row['name'] ?? ''));
				$amount = \sanitize_text_field((string) ($row['amount'] ?? ''));

				if ($name !== '') {
					$rows[] = ['name' => $name, 'amount' => $amount];
				}
			}

			$product->update_meta_data(ProductFacts::META_ACTIVE, (string) \wp_json_encode($rows));
			self::syncCannabinoidTerms($product->get_id(), $rows);
		}
		// phpcs:enable
	}

	/**
	 * Set a product's strength terms from its active-ingredient rows:
	 * "THC" / "5mg" becomes THC › 5mg, created when it does not exist yet.
	 *
	 * @param int $productId Product post ID.
	 * @param array<int, array{name: string, amount: string}>|null $rows Rows; read from the product when null.
	 *
	 * @return int[] Term IDs now on the product.
	 */
	public static function syncCannabinoidTerms(int $productId, ?array $rows = null): array
	{
		$taxonomy = ProductFacts::TAX_CANNABINOID;

		if (!\taxonomy_exists($taxonomy)) {
			return [];
		}

		$rows ??= ProductFacts::activeIngredients($productId);
		$termIds = [];

		foreach ($rows as $row) {
			$parent = self::findOrCreateTerm($row['name'], 0);

			if (!$parent) {
				continue;
			}

			if ($row['amount'] === '') {
				$termIds[] = $parent;
				continue;
			}

			$child = self::findOrCreateTerm($row['amount'], $parent, $row['amount'] . '-' . $row['name']);
			$termIds[] = $child ?: $parent;
		}

		\wp_set_object_terms($productId, $termIds, $taxonomy);

		return $termIds;
	}

	/**
	 * Find a strength term by name under a parent, or create it.
	 *
	 * @param string $name Term name.
	 * @param int $parent Parent term ID, 0 for a cannabinoid.
	 * @param string $slugBase Text the slug of a new term is built from.
	 *
	 * @return int Term ID, or 0 on failure.
	 */
	private static function findOrCreateTerm(string $name, int $parent, string $slugBase = ''): int
	{
		$taxonomy = ProductFacts::TAX_CANNABINOID;

		$found = \get_terms([
			'taxonomy' => $taxonomy,
			'name' => $name,
			'parent' => $parent,
			'hide_empty' => false,
			'number' => 1,
			'fields' => 'ids',
		]);

		if (\is_array($found) && !empty($found)) {
			return (int) $found[0];
		}

		$args = ['parent' => $parent];

		if ($slugBase !== '') {
			$args['slug'] = \sanitize_title($slugBase);
		}

		$created = \wp_insert_term($name, $taxonomy, $args);

		if (\is_wp_error($created)) {
			return 0;
		}

		// Amounts sort by size (1mg, 5mg, 10mg); a new cannabinoid goes last.
		$order = $parent
			? (int) \round(((float) $name) * 100)
			: \count(\get_terms(['taxonomy' => $taxonomy, 'parent' => 0, 'hide_empty' => false, 'fields' => 'ids']));

		\update_term_meta((int) $created['term_id'], ProductFacts::TERM_ORDER, $order);

		return (int) $created['term_id'];
	}

	/**
	 * Admin assets: the colour pickers and add-row table on products, the
	 * media picker on term screens.
	 *
	 * @param string $hook Current admin page.
	 *
	 * @return void
	 */
	public function enqueueAdmin(string $hook): void
	{
		$screen = \get_current_screen();

		if (!$screen) {
			return;
		}

		if ($screen->id === 'product') {
			\wp_enqueue_style('wp-color-picker');
			\wp_enqueue_script('wp-color-picker');
			\wp_add_inline_script('wp-color-picker', self::productScript(), 'after');
		}

		if (\in_array($screen->taxonomy, [ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CLAIM], true)) {
			\wp_enqueue_media();
			\wp_add_inline_script('media-editor', self::termScript(), 'after');
		}
	}

	/**
	 * Script for the product panel.
	 *
	 * @return string
	 */
	private static function productScript(): string
	{
		$palette = (string) \wp_json_encode(self::swatches());

		return <<<JS
jQuery(function ($) {
	$('.wc-product-color').wpColorPicker({ palettes: {$palette} });

	var tbody = $('#wc-product-active-table tbody');

	function reindex() {
		tbody.find('tr').each(function (i) {
			$(this).find('input').each(function () {
				this.name = this.name.replace(/wc_product_active\\[\\d+\\]/, 'wc_product_active[' + i + ']');
			});
		});
	}

	$('#wc-product-active-add').on('click', function () {
		var i = tbody.find('tr').length;
		tbody.append(
			'<tr><td><input type="text" list="wc-product-cannabinoids" name="wc_product_active[' + i + '][name]" placeholder="THC" style="width:100%" /></td>' +
			'<td><input type="text" name="wc_product_active[' + i + '][amount]" placeholder="5mg" style="width:100%" /></td>' +
			'<td><button type="button" class="button wc-product-active-remove">&times;</button></td></tr>'
		);
	});

	tbody.on('click', '.wc-product-active-remove', function () {
		$(this).closest('tr').remove();
		reindex();
	});
});
JS;
	}

	/**
	 * Script for the icon picker on term screens.
	 *
	 * @return string
	 */
	private static function termScript(): string
	{
		return <<<JS
jQuery(function ($) {
	var frame;

	$(document).on('click', '.wc-term-icon-pick', function (e) {
		e.preventDefault();
		var box = $(this).closest('.wc-term-icon');

		frame = wp.media({ title: 'Choose icon', multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var file = frame.state().get('selection').first().toJSON();
			box.find('input[type=hidden]').val(file.id);
			box.find('img').attr('src', file.url).show();
		});
		frame.open();
	});

	$(document).on('click', '.wc-term-icon-clear', function (e) {
		e.preventDefault();
		var box = $(this).closest('.wc-term-icon');
		box.find('input[type=hidden]').val('');
		box.find('img').hide();
	});
});
JS;
	}

	/**
	 * Term fields on the "Add new" form.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 *
	 * @return void
	 */
	public function renderTermFieldsAdd(string $taxonomy): void
	{
		foreach (self::termFields($taxonomy, null) as $field) {
			echo '<div class="form-field"><label>' . \esc_html($field['label']) . '</label>' . $field['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			echo '<p>' . \esc_html($field['help']) . '</p></div>';
		}
	}

	/**
	 * Term fields on the edit form.
	 *
	 * @param WP_Term $term Term being edited.
	 *
	 * @return void
	 */
	public function renderTermFieldsEdit(WP_Term $term): void
	{
		foreach (self::termFields($term->taxonomy, $term) as $field) {
			echo '<tr class="form-field"><th scope="row"><label>' . \esc_html($field['label']) . '</label></th><td>' . $field['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			echo '<p class="description">' . \esc_html($field['help']) . '</p></td></tr>';
		}
	}

	/**
	 * The fields a taxonomy's terms carry.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param WP_Term|null $term Term being edited, null on the add form.
	 *
	 * @return array<int, array{label: string, html: string, help: string}>
	 */
	private static function termFields(string $taxonomy, ?WP_Term $term): array
	{
		$fields = [];
		$id = $term ? $term->term_id : 0;

		if (\in_array($taxonomy, [ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CLAIM], true)) {
			$iconId = $id ? (int) \get_term_meta($id, ProductFacts::TERM_ICON, true) : 0;
			$src = $iconId ? (string) \wp_get_attachment_url($iconId) : '';

			$fields[] = [
				'label' => \__('Icon', 'delta9-digital-blocks-plugin'),
				'html' => '<div class="wc-term-icon">'
					. '<img src="' . \esc_url($src) . '" alt="" style="width:60px;height:60px;object-fit:contain;vertical-align:middle;margin-right:10px;' . ($src ? '' : 'display:none;') . '" />'
					. '<input type="hidden" name="wc_term_icon" value="' . \esc_attr($iconId ? (string) $iconId : '') . '" />'
					. '<button class="button wc-term-icon-pick">' . \esc_html__('Choose icon', 'delta9-digital-blocks-plugin') . '</button> '
					. '<button class="button wc-term-icon-clear">' . \esc_html__('Remove', 'delta9-digital-blocks-plugin') . '</button>'
					. '</div>',
				'help' => \__('SVG works best. Shown wherever this item appears on a product.', 'delta9-digital-blocks-plugin'),
			];
		}

		if ($taxonomy === ProductFacts::TAX_INGREDIENT) {
			$current = $id ? (string) \get_term_meta($id, ProductFacts::TERM_ADDS_CLAIM, true) : '';
			$claims = \get_terms(['taxonomy' => ProductFacts::TAX_CLAIM, 'hide_empty' => false]);
			$options = '<option value="">' . \esc_html__('None', 'delta9-digital-blocks-plugin') . '</option>';

			foreach (\is_array($claims) ? $claims : [] as $claim) {
				$options .= '<option value="' . \esc_attr($claim->slug) . '"' . \selected($current, $claim->slug, false) . '>' . \esc_html($claim->name) . '</option>';
			}

			$fields[] = [
				'label' => \__('Adds claim', 'delta9-digital-blocks-plugin'),
				'html' => '<select name="wc_term_adds_claim">' . $options . '</select>',
				'help' => \__('Every product with this ingredient shows this claim\'s icon, without ticking it on the product. For example Reishi adds Functional Mushroom.', 'delta9-digital-blocks-plugin'),
			];
		}

		if (\in_array($taxonomy, [ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CANNABINOID], true)) {
			$value = $id ? (string) \get_term_meta($id, ProductFacts::TERM_BENEFITS, true) : '';

			$fields[] = [
				'label' => \__('Benefit lines', 'delta9-digital-blocks-plugin'),
				'html' => '<textarea name="wc_term_benefits" rows="5" cols="40">' . \esc_textarea($value) . '</textarea>',
				'help' => $taxonomy === ProductFacts::TAX_CANNABINOID
					? \__('One per line. Shown under this cannabinoid on every product that contains it. Only needed on the cannabinoid itself, not on its doses.', 'delta9-digital-blocks-plugin')
					: \__('One per line. Shown under this ingredient on every product that contains it.', 'delta9-digital-blocks-plugin'),
			];
		}

		if (!empty($fields)) {
			$fields[0]['html'] = \wp_nonce_field('wc_term_fields_save', 'wc_term_fields_nonce', false, false) . $fields[0]['html'];
		}

		return $fields;
	}

	/**
	 * Save the term fields.
	 *
	 * @param int $termId Term ID.
	 *
	 * @return void
	 */
	public function saveTermFields(int $termId): void
	{
		if (
			!isset($_POST['wc_term_fields_nonce'])
			|| !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['wc_term_fields_nonce'])), 'wc_term_fields_save')
		) {
			return;
		}

		if (isset($_POST['wc_term_icon'])) {
			$iconId = \absint(\wp_unslash($_POST['wc_term_icon']));
			$iconId ? \update_term_meta($termId, ProductFacts::TERM_ICON, $iconId) : \delete_term_meta($termId, ProductFacts::TERM_ICON);
		}

		if (isset($_POST['wc_term_adds_claim'])) {
			$claim = \sanitize_title(\wp_unslash($_POST['wc_term_adds_claim']));
			$claim !== '' ? \update_term_meta($termId, ProductFacts::TERM_ADDS_CLAIM, $claim) : \delete_term_meta($termId, ProductFacts::TERM_ADDS_CLAIM);
		}

		if (isset($_POST['wc_term_benefits'])) {
			\update_term_meta($termId, ProductFacts::TERM_BENEFITS, \sanitize_textarea_field(\wp_unslash($_POST['wc_term_benefits'])));
		}
	}

	/**
	 * When feelings are set on a product, add the moods they sit under, so
	 * the mood never needs ticking by hand.
	 *
	 * @param int $objectId Object ID.
	 * @param array<int|string> $terms Terms passed to wp_set_object_terms().
	 * @param int[] $ttIds Term taxonomy IDs now on the object.
	 * @param string $taxonomy Taxonomy slug.
	 *
	 * @return void
	 */
	public function addParentMoods($objectId, $terms, $ttIds, $taxonomy): void
	{
		if ($taxonomy !== ProductFacts::TAX_MOOD) {
			return;
		}

		self::withParentMoods((int) $objectId);
	}

	/**
	 * Give a duplicated product the original's moods, strengths, ingredients
	 * and claims.
	 *
	 * WooCommerce's Duplicate copies every field but, of the taxonomies, only
	 * categories and tags; without this the copy has no moods, no ingredient
	 * list and no claim icons. Badges are left off on purpose: a new product
	 * should not start out as "#1 Best Seller".
	 *
	 * @param \WC_Product $duplicate The new draft.
	 * @param \WC_Product $product The product it was copied from.
	 *
	 * @return void
	 */
	public function copyTerms($duplicate, $product): void
	{
		if (!$duplicate instanceof \WC_Product || !$product instanceof \WC_Product) {
			return;
		}

		$taxonomies = [ProductFacts::TAX_MOOD, ProductFacts::TAX_CANNABINOID, ProductFacts::TAX_INGREDIENT, ProductFacts::TAX_CLAIM];

		foreach ($taxonomies as $taxonomy) {
			$termIds = \wp_get_object_terms($product->get_id(), $taxonomy, ['fields' => 'ids']);

			if (\is_array($termIds) && !empty($termIds)) {
				\wp_set_object_terms($duplicate->get_id(), \array_map('intval', $termIds), $taxonomy);
			}
		}
	}

	/**
	 * Add missing ancestor moods to a product's mood terms.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return void
	 */
	public static function withParentMoods(int $productId): void
	{
		$current = \wp_get_object_terms($productId, ProductFacts::TAX_MOOD, ['fields' => 'ids']);

		if (!\is_array($current) || empty($current)) {
			return;
		}

		$current = \array_map('intval', $current);
		$missing = [];

		foreach ($current as $termId) {
			foreach (\get_ancestors($termId, ProductFacts::TAX_MOOD, 'taxonomy') as $ancestor) {
				if (!\in_array((int) $ancestor, $current, true)) {
					$missing[] = (int) $ancestor;
				}
			}
		}

		if (!empty($missing)) {
			// Appending fires this hook again; the second pass finds nothing missing.
			\wp_set_object_terms($productId, \array_values(\array_unique($missing)), ProductFacts::TAX_MOOD, true);
		}
	}

	/**
	 * Print each product's colours as CSS variables on its `.post-{ID}`
	 * element, so cards and pages colour themselves without a rule per
	 * product in the stylesheet.
	 *
	 * @return void
	 */
	public function printColors(): void
	{
		$ids = \get_posts([
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => 200,
			'fields' => 'ids',
			'orderby' => 'ID',
			'order' => 'ASC',
			'no_found_rows' => true,
		]);

		$css = '';

		foreach ($ids as $id) {
			$colors = ProductFacts::colors((int) $id);

			if ($colors['bg'] === '' || $colors['accent'] === '') {
				continue;
			}

			$css .= \sprintf(
				'.post-%1$d{--product-bg:%2$s;--product-accent:%3$s;--product-ink:%4$s}',
				(int) $id,
				$colors['bg'],
				$colors['accent'],
				$colors['ink']
			);
		}

		if ($css !== '') {
			echo '<style id="wc-product-colors">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex colours validated by sanitize_hex_color().
		}
	}
}
