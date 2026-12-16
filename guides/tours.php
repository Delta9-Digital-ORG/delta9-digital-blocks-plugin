<?php

/**
 * Admin guides: tours of this plugin's WooCommerce product extras, read by the Delta9 Admin
 * Guides plugin (registered in delta9-digital-blocks-plugin.php). Only read when that plugin is
 * active; the tours only show on sites with WooCommerce.
 *
 * Bump a tour's `version` (and add a `changelog` line) whenever its steps change.
 * Check with `wp d9-guide lint wp-content/plugins/delta9-digital-blocks-plugin/guides`.
 *
 * @package Delta9DigitalBlocksPlugin
 */

declare(strict_types=1);

$d9bLatestProduct = static function (): string {
	$ids = \get_posts([
		'post_type' => 'product',
		'post_status' => ['publish', 'draft', 'private'],
		'numberposts' => 1,
		'orderby' => 'modified',
		'fields' => 'ids',
	]);

	return $ids ? 'post.php?post=' . (int) $ids[0] . '&action=edit' : 'post-new.php?post_type=product';
};

return [
	'id' => 'blocks',
	'label' => \__('Product extras', 'delta9-digital-blocks-plugin'),
	'tours' => [
		[
			'id' => 'blocks.product-extras',
			'version' => 1,
			'title' => \__('Badges, packs and benefits', 'delta9-digital-blocks-plugin'),
			'summary' => \__('The product badge, Day/Night/Any Time, pack prices and top benefits.', 'delta9-digital-blocks-plugin'),
			'minutes' => 4,
			'screen' => ['product'],
			'entry_url' => $d9bLatestProduct,
			'capability' => 'edit_products',
			'requires' => ['woocommerce', 'taxonomy:product_badge'],
			'track' => ['shop-manager'],
			'steps' => [
				[
					'title' => \__('Extras on this site', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>Besides WooCommerce\'s own fields, your products have four extras built for this site. This tour shows each one and what it changes in the shop.</p>', 'delta9-digital-blocks-plugin'),
				],
				[
					'target' => '#tagsdiv-product_badge',
					'placement' => 'left',
					'title' => \__('Badge', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>The label on the product photo, such as <em>#1 Best Seller</em> or <em>New</em>. Tick one; only one shows.</p><p>Two badges set themselves: an out-of-stock product reads <em>Sold Out</em> (or <em>Coming Soon</em> if you ticked that), and a product with a sale price reads <em>Price Drop</em>. Both win over a ticked badge.</p>', 'delta9-digital-blocks-plugin'),
					'before' => [['scroll' => '#tagsdiv-product_badge']],
				],
				[
					'target' => '#product_catdiv',
					'placement' => 'left',
					'title' => \__('Day, Night or Any Time', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>The product\'s time of day comes from its category under <strong>Mood</strong>. Tick one of them, as well as the flavour categories.</p><p>It labels the product page and is added to the item\'s name on orders and order emails, so packers can tell same-flavour products apart.</p>', 'delta9-digital-blocks-plugin'),
					'before' => [['scroll' => '#product_catdiv']],
				],
				[
					'target' => '#dropdown_pack_options',
					'placement' => 'top',
					'title' => \__('Pack options', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>The pack sizes shoppers pick from on the product page. Each row is a label, a quantity in single packs (1 = one 4-pack, 3 = a 12-pack) and the total price for that size.</p><p>Larger orders are priced from the biggest size that fits, plus single packs. Leave the table empty to hide the picker.</p>', 'delta9-digital-blocks-plugin'),
					'before' => [['scroll' => '#dropdown_pack_options']],
				],
				[
					'target' => '#product_top_benefits',
					'placement' => 'top',
					'title' => \__('Top benefits', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>Short benefits for this product, one per row, such as <em>Body Wellness</em>.</p><p>They show where the product page is set to show top benefits. Leave empty and the page uses the descriptions of the product\'s categories instead.</p>', 'delta9-digital-blocks-plugin'),
					'before' => [['scroll' => '#product_top_benefits']],
				],
				[
					'target' => '#publishing-action',
					'placement' => 'left',
					'title' => \__('Save', 'delta9-digital-blocks-plugin'),
					'content' => \__('<strong>Update</strong> saves the extras with the rest of the product.', 'delta9-digital-blocks-plugin'),
					'before' => [['scroll' => '#submitdiv']],
				],
			],
		],
		[
			'id' => 'blocks.badges',
			'version' => 1,
			'title' => \__('Product badges', 'delta9-digital-blocks-plugin'),
			'summary' => \__('The list of badges, and which one shows when a product has several.', 'delta9-digital-blocks-plugin'),
			'minutes' => 2,
			'screen' => ['edit-product_badge'],
			'entry_url' => 'edit-tags.php?taxonomy=product_badge&post_type=product',
			'capability' => 'manage_categories',
			'requires' => ['woocommerce', 'taxonomy:product_badge'],
			'track' => ['shop-manager'],
			'steps' => [
				[
					'title' => \__('Product badges', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>Badges are the labels on product photos across the shop. Tick one on a product\'s edit screen.</p><p><em>Sold Out</em> and <em>Price Drop</em> are not listed here: they come from stock and sale price on their own.</p>', 'delta9-digital-blocks-plugin'),
				],
				[
					'target' => '#the-list',
					'placement' => 'top',
					'title' => \__('Your badges', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>Rename one to change its wording everywhere. The <strong>Count</strong> column shows how many products use it.</p><p>If a product has several, the first of Coming Soon, #1 Best Seller, New and Staff Favorite wins; badges you add come after those, in A to Z order.</p>', 'delta9-digital-blocks-plugin'),
				],
				[
					'target' => '#tag-name',
					'placement' => 'right',
					'title' => \__('Add a badge', 'delta9-digital-blocks-plugin'),
					'content' => \__('Type the wording and press <strong>Add New Badge</strong>. Keep it to two or three words so it fits on the photo.', 'delta9-digital-blocks-plugin'),
				],
				[
					'title' => \__('Deleting', 'delta9-digital-blocks-plugin'),
					'content' => \__('<p>Deleting a badge removes it from every product. The four starting badges are not recreated once deleted, so rename one rather than deleting it.</p>', 'delta9-digital-blocks-plugin'),
				],
			],
		],
	],
];
