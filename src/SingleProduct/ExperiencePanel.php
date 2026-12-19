<?php

/**
 * Shared renderer for the single-product block's "The Experience" tab.
 *
 * The tab repeats what the product card shows on hover in the shop grids,
 * from the same product data. Where ProductFacts exists (the product data
 * structure that moved facts off product_cat), it is read through that, the
 * same rows the card prints; otherwise from the legacy product_cat wrapper
 * terms (Active Ingredients › CBG › 10mg, Nutrition Facts › Sugars › 0):
 *
 * 1. Mood (Daytime / Nighttime / Anytime) in a centered thick-bordered box.
 * 2. The top-benefit pills, then the cana facts: per-cannabinoid dosages
 *    ("10MG CBG  10MG THC") from the Active Ingredients terms. The pills come
 *    from the product-ingredients block's own template, so the tab and the
 *    card hover pick, order and cap the benefits the same way.
 * 3. A stat row: NO HANGOVER, sugar and calories. Sugar and calories are the
 *    product's Nutrition Facts terms (Sugars → "0", Calories → "0"), the same
 *    numbers the card hover prints.
 *
 * Everything is optional: a product missing a term just drops that piece,
 * and a product with none of them returns an empty string.
 *
 * @package Delta9DigitalBlocksPlugin
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\SingleProduct;

use Delta9DigitalBlocksPlugin\ProductData\ProductFacts;
use Delta9DigitalBlocksPlugin\ProductMood\ProductMood;
use Delta9DigitalBlocksPluginVendor\EightshiftLibs\Helpers\Helpers;

/**
 * ExperiencePanel class.
 */
final class ExperiencePanel
{
	/**
	 * Wrapper term of the per-cannabinoid dosages (CBG → 10mg).
	 */
	private const ACTIVE_INGREDIENTS_SLUG = 'active-ingredients';

	/**
	 * Wrapper term of the card's nutrition numbers (Calories → 0, Sugars → 0).
	 */
	private const NUTRITION_FACTS_SLUG = 'nutrition-facts';

	/**
	 * Render the tab body for one product.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string Panel markup (escaped), or '' when the product has no data.
	 */
	public static function render(int $productId): string
	{
		$mood = ProductMood::getName($productId);
		$dosages = self::pairs($productId, 'active-ingredients', self::ACTIVE_INGREDIENTS_SLUG);
		$benefits = self::benefitsHtml($productId);
		$nutrition = self::pairs($productId, 'nutrition-facts', self::NUTRITION_FACTS_SLUG);

		$sugar = self::valueFor($nutrition, 'sugar');
		$calories = self::valueFor($nutrition, 'calorie');

		$out = '';

		if ('' !== $mood) {
			// The term name as-is ("Daytime"), as the card hover prints it.
			$out .= \sprintf(
				'<div class="yb-single-product__experience__mood"><span>%s</span></div>',
				\esc_html($mood)
			);
		}

		if (!empty($dosages) || '' !== $benefits) {
			$out .= '<div class="yb-single-product__experience__facts">';

			// Benefit pills first, the cannabinoid dosages under them.
			$out .= $benefits;

			if (!empty($dosages)) {
				$out .= '<ul class="yb-single-product__experience__dosages">';
				foreach ($dosages as $dosage) {
					$out .= \sprintf(
						'<li><span class="yb-single-product__experience__amount">%s</span> <span class="yb-single-product__experience__cannabinoid">%s</span></li>',
						\esc_html($dosage['value']),
						\esc_html($dosage['name'])
					);
				}
				$out .= '</ul>';
			}

			$out .= '</div>';
		}

		// The stat row always leads with NO HANGOVER; sugar and calories join
		// it when the product carries those terms. No unit after the numbers:
		// the label says what they are, and calories have no gram unit.
		$stats = [
			self::stat(\__('No', 'delta9-digital-blocks-plugin'), '', \__('Hangover', 'delta9-digital-blocks-plugin')),
		];

		if ('' !== $sugar) {
			$stats[] = self::stat($sugar, '', \__('Sugar', 'delta9-digital-blocks-plugin'));
		}

		if ('' !== $calories) {
			$stats[] = self::stat($calories, '', \__('Calories', 'delta9-digital-blocks-plugin'));
		}

		// Without any product data the tab would be a lone NO HANGOVER, which
		// says nothing about this product; leave it empty instead.
		if ('' === $out && 1 === \count($stats)) {
			return '';
		}

		$out .= '<ul class="yb-single-product__experience__stats">' . \implode('', $stats) . '</ul>';

		return '<div class="yb-single-product__experience">' . $out . '</div>';
	}

	/**
	 * One stat: big value, optional small unit, label underneath.
	 *
	 * @param string $value Big number or word ("0", "No").
	 * @param string $unit  Unit printed small after the value ("g"), or ''.
	 * @param string $label Label under the value.
	 *
	 * @return string
	 */
	private static function stat(string $value, string $unit, string $label): string
	{
		return \sprintf(
			'<li class="yb-single-product__experience__stat"><span class="yb-single-product__experience__statValue">%s%s</span><span class="yb-single-product__experience__statLabel">%s</span></li>',
			\esc_html($value),
			'' === $unit ? '' : '<small>' . \esc_html($unit) . '</small>',
			\esc_html($label)
		);
	}

	/**
	 * Name → value pairs for one data set ("CBG" / "10mg", "Calories" / "0").
	 *
	 * Read through ProductFacts::rows() when that class exists, the same rows
	 * the card hover prints; otherwise from the product_cat wrapper terms.
	 *
	 * @param int    $productId   Product post ID.
	 * @param string $key         ProductFacts::rows() data set.
	 * @param string $wrapperSlug Legacy top-level product_cat slug.
	 *
	 * @return array<int, array{name: string, slug: string, value: string}>
	 */
	private static function pairs(int $productId, string $key, string $wrapperSlug): array
	{
		if (!\class_exists(ProductFacts::class)) {
			return self::childValues($productId, $wrapperSlug);
		}

		$out = [];

		foreach (ProductFacts::rows($productId, $key) as $row) {
			$value = (string) ($row['children'][0] ?? '');

			if ('' === $value) {
				continue;
			}

			$out[] = [
				'name' => (string) $row['name'],
				'slug' => \sanitize_title((string) $row['name']),
				'value' => $value,
			];
		}

		return $out;
	}

	/**
	 * The product's terms two levels under a wrapper term, as name → value
	 * pairs: Active Ingredients › CBG › 10mg gives `CBG` / `10mg`.
	 *
	 * Ordered by the child term's name, which is how the card hover lists
	 * them (wp_get_post_terms' default order).
	 *
	 * @param int    $productId   Product post ID.
	 * @param string $wrapperSlug Top-level product_cat slug.
	 *
	 * @return array<int, array{name: string, slug: string, value: string}>
	 */
	private static function childValues(int $productId, string $wrapperSlug): array
	{
		$wrapper = \get_term_by('slug', $wrapperSlug, 'product_cat');
		if (!$wrapper instanceof \WP_Term) {
			return [];
		}

		$terms = \wp_get_post_terms($productId, 'product_cat');
		if (\is_wp_error($terms) || empty($terms)) {
			return [];
		}

		$children = [];
		$valuesByParent = [];

		foreach ($terms as $term) {
			if ((int) $term->parent === (int) $wrapper->term_id) {
				$children[] = $term;
				continue;
			}
			$valuesByParent[(int) $term->parent][] = $term->name;
		}

		\usort($children, static fn ($a, $b) => \strcasecmp($a->name, $b->name));

		$out = [];
		foreach ($children as $child) {
			$values = $valuesByParent[(int) $child->term_id] ?? [];
			if (empty($values)) {
				continue;
			}
			$out[] = [
				'name' => (string) $child->name,
				'slug' => (string) $child->slug,
				'value' => (string) $values[0],
			];
		}

		return $out;
	}

	/**
	 * First value whose child term name or slug contains a needle.
	 *
	 * @param array<int, array{name: string, slug: string, value: string}> $pairs  From childValues().
	 * @param string                                                       $needle Lowercase fragment ("sugar").
	 *
	 * @return string
	 */
	private static function valueFor(array $pairs, string $needle): string
	{
		foreach ($pairs as $pair) {
			if (
				false !== \stripos($pair['name'], $needle)
				|| false !== \stripos($pair['slug'], $needle)
			) {
				return $pair['value'];
			}
		}

		return '';
	}

	/**
	 * Top-benefit pills, rendered by the product-ingredients block template
	 * with the attributes the card hover uses ("Top Benefits", bordered,
	 * reverse order). That template reads the global $product, so it is
	 * pointed at this product for the call and restored afterwards — the
	 * block also renders inside product loops, and the editor preview's REST
	 * request has no global product at all.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	private static function benefitsHtml(int $productId): string
	{
		$target = \wc_get_product($productId);
		if (!$target instanceof \WC_Product) {
			return '';
		}

		global $product;
		$previous = $product ?? null;
		$product = $target; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored in finally.

		try {
			$html = Helpers::render(
				'product-ingredients',
				[
					'blockClass' => 'yb-single-product__experience__benefits',
					'productIngredientsDisplay' => ['value' => 'top-benefits'],
					'productIngredientsBorder' => true,
					'productIngredientsFormat' => ['value' => 'Reverse Order'],
				],
				'blocks'
			);
		} catch (\Throwable $e) {
			$html = '';
		} finally {
			$product = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return \trim($html);
	}
}
