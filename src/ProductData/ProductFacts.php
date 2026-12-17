<?php

/**
 * Product facts: the one read path for a product's structured data.
 *
 * Every block, the single-product state, the mini-cart and the order hooks
 * ask this class instead of walking taxonomies themselves, so each fact has
 * one home:
 *
 * - One product, one value  -> a field on the product (post meta).
 * - Shared between products -> a term (mood, ingredient, claim).
 * - Anything derivable      -> worked out here, never edited.
 *
 * @package Delta9DigitalBlocksPlugin\ProductData
 */

declare(strict_types=1);

namespace Delta9DigitalBlocksPlugin\ProductData;

use WP_Term;

/**
 * Class ProductFacts
 */
final class ProductFacts
{
	public const TAX_MOOD = 'product_mood';
	public const TAX_INGREDIENT = 'product_ingredient';
	public const TAX_CANNABINOID = 'product_cannabinoid';
	public const TAX_CLAIM = 'product_claim';

	public const META_ACTIVE = '_wc_product_active_ingredients';
	public const META_BASIS = '_wc_product_dose_basis';
	public const META_TYPE_LINE = '_wc_product_type_line';
	public const META_CHIPS = '_product_top_benefits';
	public const META_CARD_BG = '_yb_card_bg';
	public const META_ACCENT = '_yb_name_color';
	public const META_CARD_LABEL = '_yb_card_label';

	public const TERM_BENEFITS = 'benefit_lines';
	public const TERM_ADDS_CLAIM = 'adds_claim';
	public const TERM_ICON = 'thumbnail_id';

	/** Term meta WooCommerce writes when terms are dragged into order. */
	public const TERM_ORDER = 'order';

	public const BASIS_SERVING = 'per-serving';
	public const BASIS_CONTAINER = 'per-container';

	/**
	 * Active ingredient rows, in the order typed on the product.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return array<int, array{name: string, amount: string}>
	 */
	public static function activeIngredients(int $productId): array
	{
		$raw = \get_post_meta($productId, self::META_ACTIVE, true);
		$rows = \is_string($raw) && $raw !== '' ? \json_decode($raw, true) : $raw;

		if (!\is_array($rows)) {
			return [];
		}

		$out = [];

		foreach ($rows as $row) {
			$name = \trim((string) ($row['name'] ?? ''));
			$amount = \trim((string) ($row['amount'] ?? ''));

			if ($name !== '') {
				$out[] = ['name' => $name, 'amount' => $amount];
			}
		}

		return $out;
	}

	/**
	 * The row the round badge shows: THC when the product has it, else the first row.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return array{name: string, amount: string}|null
	 */
	public static function headlineIngredient(int $productId): ?array
	{
		$rows = self::activeIngredients($productId);

		foreach ($rows as $row) {
			if (\strtoupper($row['name']) === 'THC') {
				return $row;
			}
		}

		return $rows[0] ?? null;
	}

	/**
	 * Dose basis slug: per-serving or per-container.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	public static function doseBasis(int $productId): string
	{
		$basis = (string) \get_post_meta($productId, self::META_BASIS, true);

		return $basis === self::BASIS_CONTAINER ? self::BASIS_CONTAINER : self::BASIS_SERVING;
	}

	/**
	 * Dose basis as printed around the badge.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	public static function doseBasisLabel(int $productId): string
	{
		return self::doseBasis($productId) === self::BASIS_CONTAINER
			? \__('Per Container', 'delta9-digital-blocks-plugin')
			: \__('Per Serving', 'delta9-digital-blocks-plugin');
	}

	/**
	 * Line under the title on the card ("Sparkling Water").
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return string
	 */
	public static function typeLine(int $productId): string
	{
		return \trim((string) \get_post_meta($productId, self::META_TYPE_LINE, true));
	}

	/**
	 * Terms of one taxonomy on a product, sorted by name. Never a WP_Error.
	 *
	 * @param int $productId Product post ID.
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return WP_Term[]
	 */
	public static function terms(int $productId, string $taxonomy): array
	{
		if (!\taxonomy_exists($taxonomy)) {
			return [];
		}

		$terms = \get_the_terms($productId, $taxonomy);

		if (!\is_array($terms)) {
			return [];
		}

		// Dragged order first (moods, strengths, claims), then by name.
		\usort($terms, static function (WP_Term $a, WP_Term $b): int {
			$order = (int) \get_term_meta($a->term_id, self::TERM_ORDER, true) <=> (int) \get_term_meta($b->term_id, self::TERM_ORDER, true);

			return $order ?: \strcasecmp($a->name, $b->name);
		});

		return $terms;
	}

	/**
	 * The product's top-level mood (Daytime / Nighttime / Anytime), or null.
	 *
	 * Ticking a feeling is enough: its parent is found here, so a missed
	 * parent tick never hides anything.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return WP_Term|null
	 */
	public static function mood(int $productId): ?WP_Term
	{
		foreach (self::terms($productId, self::TAX_MOOD) as $term) {
			$current = $term;

			while ($current->parent) {
				$parent = \get_term((int) $current->parent, self::TAX_MOOD);

				if (!$parent instanceof WP_Term) {
					break;
				}

				$current = $parent;
			}

			return $current;
		}

		return null;
	}

	/**
	 * The feelings ticked on the product (children of a mood), by name.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return WP_Term[]
	 */
	public static function feelings(int $productId): array
	{
		return \array_values(\array_filter(
			self::terms($productId, self::TAX_MOOD),
			static fn(WP_Term $term): bool => (int) $term->parent !== 0
		));
	}

	/**
	 * Benefit lines stored once on a term, one per line.
	 *
	 * @param WP_Term $term Ingredient or cannabinoid term.
	 *
	 * @return string[]
	 */
	public static function termBenefits(WP_Term $term): array
	{
		$raw = (string) \get_term_meta($term->term_id, self::TERM_BENEFITS, true);
		$lines = \preg_split('/\r\n|\r|\n/', $raw) ?: [];

		return \array_values(\array_filter(\array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
	}

	/**
	 * The top-level cannabinoid term for a name ("THC"), or null.
	 *
	 * @param string $name Cannabinoid name as typed on the product.
	 *
	 * @return WP_Term|null
	 */
	public static function cannabinoidTerm(string $name): ?WP_Term
	{
		if (!\taxonomy_exists(self::TAX_CANNABINOID)) {
			return null;
		}

		$terms = \get_terms([
			'taxonomy' => self::TAX_CANNABINOID,
			'name' => $name,
			'parent' => 0,
			'hide_empty' => false,
			'number' => 1,
		]);

		return (\is_array($terms) && isset($terms[0]) && $terms[0] instanceof WP_Term) ? $terms[0] : null;
	}

	/**
	 * Chips on the card: the product's own list when one is typed, otherwise
	 * its ticked feelings.
	 *
	 * @param int $productId Product post ID.
	 * @param int $max Most chips to return; 0 for all.
	 *
	 * @return string[]
	 */
	public static function chips(int $productId, int $max = 4): array
	{
		$raw = \get_post_meta($productId, self::META_CHIPS, true);
		$chips = \is_string($raw) && $raw !== '' ? \json_decode($raw, true) : [];
		$chips = \is_array($chips) ? \array_values(\array_filter(\array_map('strval', $chips))) : [];

		if (empty($chips)) {
			$chips = \array_map(static fn(WP_Term $term): string => $term->name, self::feelings($productId));
		}

		return $max > 0 ? \array_slice($chips, 0, $max) : $chips;
	}

	/**
	 * The product's two colours, plus the darker of the two for text on white.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return array{bg: string, accent: string, ink: string} Hex colours or ''.
	 */
	public static function colors(int $productId): array
	{
		$bg = (string) \sanitize_hex_color((string) \get_post_meta($productId, self::META_CARD_BG, true));
		$accent = (string) \sanitize_hex_color((string) \get_post_meta($productId, self::META_ACCENT, true));

		$ink = $accent;

		if ($bg !== '' && ($accent === '' || self::luma($bg) < self::luma($accent))) {
			$ink = $bg;
		}

		return ['bg' => $bg, 'accent' => $accent, 'ink' => $ink];
	}

	/**
	 * Relative brightness of a hex colour, 0 (black) to 1 (white).
	 *
	 * @param string $hex Hex colour.
	 *
	 * @return float
	 */
	public static function luma(string $hex): float
	{
		$hex = \ltrim($hex, '#');

		if (\strlen($hex) === 3) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if (\strlen($hex) !== 6 || !\ctype_xdigit($hex)) {
			return 1.0;
		}

		return (
			0.2126 * \hexdec(\substr($hex, 0, 2))
			+ 0.7152 * \hexdec(\substr($hex, 2, 2))
			+ 0.0722 * \hexdec(\substr($hex, 4, 2))
		) / 255;
	}

	/**
	 * Leading number of a nutrition line: "10" from "10", "2.5" from "2.5g (5%)".
	 *
	 * @param int $productId Product post ID.
	 * @param string $key Nutrition line key, e.g. `calories`, `total_sugars`.
	 *
	 * @return string '' when the line is empty.
	 */
	public static function nutritionNumber(int $productId, string $key): string
	{
		$value = \trim((string) \get_post_meta($productId, "_custom_product_nf_{$key}_text_field", true));

		if ($value === '') {
			return '';
		}

		return \preg_match('/^[<>]?\s*\d+(?:\.\d+)?/', $value, $match) ? \str_replace(' ', '', $match[0]) : $value;
	}

	/**
	 * A product's data in the shape the card and list blocks print:
	 * a list of rows, each with a name, an optional icon and child lines.
	 *
	 * `$key` is the value editors already pick in those blocks ("mood",
	 * "ingredients", "active-ingredients"…), so existing block instances
	 * keep working unchanged.
	 *
	 * @param int $productId Product post ID.
	 * @param string $key Data set to return.
	 *
	 * @return array<int, array{name: string, iconId: int, children: string[]}>
	 */
	public static function rows(int $productId, string $key): array
	{
		$rows = [];

		switch ($key) {
			case 'mood':
				$mood = self::mood($productId);

				if ($mood) {
					$rows[] = self::row($mood->name, \array_map(
						static fn(WP_Term $term): string => $term->name,
						self::feelings($productId)
					));
				}
				break;

			case 'ingredients':
				foreach (self::terms($productId, self::TAX_INGREDIENT) as $term) {
					$rows[] = self::row(
						$term->name,
						self::termBenefits($term),
						(int) \get_term_meta($term->term_id, self::TERM_ICON, true)
					);
				}
				break;

			case 'active-ingredients':
				foreach (self::activeIngredients($productId) as $row) {
					$rows[] = self::row($row['name'], $row['amount'] !== '' ? [$row['amount']] : []);
				}
				break;

			case 'active-ingredient-label':
				$headline = self::headlineIngredient($productId);

				if ($headline) {
					$rows[] = self::row(
						self::doseBasisLabel($productId),
						[\trim($headline['amount'] . ' ' . $headline['name'])]
					);
				}
				break;

			case 'cana-facts':
				foreach (self::activeIngredients($productId) as $row) {
					$term = self::cannabinoidTerm($row['name']);
					$benefits = $term ? self::termBenefits($term) : [];

					if (!empty($benefits)) {
						$rows[] = self::row($row['name'], $benefits);
					}
				}
				break;

			case 'nutrition-facts':
				$lines = [
					'calories' => \__('Calories', 'delta9-digital-blocks-plugin'),
					'total_sugars' => \__('Sugars', 'delta9-digital-blocks-plugin'),
				];

				foreach ($lines as $lineKey => $label) {
					$number = self::nutritionNumber($productId, $lineKey);

					if ($number !== '') {
						$rows[] = self::row($label, [$number]);
					}
				}
				break;

			case 'product-type':
				$typeLine = self::typeLine($productId);

				if ($typeLine !== '') {
					$rows[] = self::row($typeLine);
				}
				break;

			case 'claims':
				foreach (self::claims($productId) as $claim) {
					$rows[] = $claim;
				}
				break;
		}

		/**
		 * Filters the rows a product block prints for one data set.
		 *
		 * @param array<int, array{name: string, iconId: int, children: string[]}> $rows Rows.
		 * @param int $productId Product post ID.
		 * @param string $key Data set.
		 */
		return (array) \apply_filters('wc_product_facts_rows', $rows, $productId, $key);
	}

	/**
	 * Claims icons for a product: its ticked claims plus any claim one of
	 * its ingredients adds (Reishi adds "Functional Mushroom"). The second
	 * kind is worked out, never ticked. Both are listed in the order dragged
	 * on Products -> Claims.
	 *
	 * @param int $productId Product post ID.
	 *
	 * @return array<int, array{name: string, iconId: int, children: string[], slug: string}>
	 */
	public static function claims(int $productId): array
	{
		$claims = [];

		foreach (self::terms($productId, self::TAX_CLAIM) as $term) {
			$claims[$term->term_id] = $term;
		}

		foreach (self::terms($productId, self::TAX_INGREDIENT) as $ingredient) {
			$slug = (string) \get_term_meta($ingredient->term_id, self::TERM_ADDS_CLAIM, true);
			$claim = $slug !== '' ? \get_term_by('slug', $slug, self::TAX_CLAIM) : null;

			if ($claim instanceof WP_Term) {
				$claims[$claim->term_id] = $claim;
			}
		}

		// One order for both kinds: the order dragged on Products -> Claims.
		\usort($claims, static function (WP_Term $a, WP_Term $b): int {
			$order = (int) \get_term_meta($a->term_id, self::TERM_ORDER, true) <=> (int) \get_term_meta($b->term_id, self::TERM_ORDER, true);

			return $order ?: \strcasecmp($a->name, $b->name);
		});

		$rows = [];

		foreach ($claims as $term) {
			// The slug lets a theme style one claim, e.g. hide the name under an
			// icon that already spells it out.
			$rows[] = self::row($term->name, [], (int) \get_term_meta($term->term_id, self::TERM_ICON, true)) + ['slug' => $term->slug];
		}

		return $rows;
	}

	/**
	 * Read an SVG icon for inline output, scoped to its attachment.
	 *
	 * Icons are printed inline, and design-tool exports carry a <style> block
	 * with generic names (.cls-1). Inline, those rules apply to the whole page,
	 * so one icon can recolour or hide another. Every class and id in the file
	 * gets an "i{attachment id}-" prefix, in the markup and in the style rules.
	 *
	 * @param int $attachmentId Attachment ID of an SVG upload.
	 * @param int $size Width and height to print.
	 *
	 * @return string SVG markup, or '' if the attachment is not a readable SVG.
	 */
	public static function inlineIcon(int $attachmentId, int $size = 100): string
	{
		$path = $attachmentId ? (string) \get_attached_file($attachmentId) : '';

		if ($path === '' || \strtolower((string) \pathinfo($path, \PATHINFO_EXTENSION)) !== 'svg' || !\is_readable($path)) {
			return '';
		}

		$svg = (string) \file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$svg = (string) \preg_replace('/<\?xml[^>]*\?>/', '', $svg);
		$prefix = 'i' . $attachmentId . '-';

		// class="a b" and id="x" in the markup.
		$svg = (string) \preg_replace_callback(
			'/\s(class|id)="([^"]*)"/',
			static function (array $m) use ($prefix): string {
				$names = \preg_split('/\s+/', \trim($m[2])) ?: [];
				return ' ' . $m[1] . '="' . \implode(' ', \array_map(static fn(string $n): string => $prefix . $n, \array_filter($names))) . '"';
			},
			$svg
		);

		// .name and #name selectors inside <style>.
		$svg = (string) \preg_replace_callback(
			'/<style([^>]*)>(.*?)<\/style>/s',
			static function (array $m) use ($prefix): string {
				$css = (string) \preg_replace('/([.#])(-?[A-Za-z_][\w-]*)(?=[^{}]*\{)/', '$1' . $prefix . '$2', $m[2]);
				return '<style' . $m[1] . '>' . $css . '</style>';
			},
			$svg
		);

		// url(#x) and href="#x" references.
		$svg = (string) \preg_replace('/url\(#([\w-]+)\)/', 'url(#' . $prefix . '$1)', $svg);
		$svg = (string) \preg_replace('/(href)="#([\w-]+)"/', '$1="#' . $prefix . '$2"', $svg);

		return (string) \preg_replace('/<svg/', '<svg height="' . $size . '" width="' . $size . '"', $svg, 1);
	}

	/**
	 * Build one row.
	 *
	 * @param string $name Row name.
	 * @param string[] $children Child lines.
	 * @param int $iconId Attachment ID of the icon, or 0.
	 *
	 * @return array{name: string, iconId: int, children: string[]}
	 */
	private static function row(string $name, array $children = [], int $iconId = 0): array
	{
		return ['name' => $name, 'iconId' => $iconId, 'children' => \array_values($children)];
	}
}
