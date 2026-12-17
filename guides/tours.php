<?php
/**
 * Guides pack: product data (Delta9 Admin Guides).
 *
 * Tours for the product data this plugin adds: the Product details tab, the
 * Pack options and Card chips boxes, copying, hiding and removing products,
 * and the Moods, Strengths, Ingredients, Claims and Tags screens. The Delta9 Admin Guides plugin finds this folder on its
 * own (guides/tours.php in an active plugin); nothing here runs without it.
 *
 * Copy stays generic because this plugin is shared between sites. A site's
 * illustrated how-to lives in its theme (guides/docs/product-data.md); each
 * tour links to it with 'doc:theme/product-data', and the link is left out
 * on a site without that guide.
 *
 * When a field or screen in src/ProductData changes, update the tour here in
 * the same pull request, bump its 'version' and add a 'changelog' line.
 *
 * Selectors checked on WordPress 7.1.5 + WooCommerce 11.0.1, 17 Dec 2026.
 *
 * @package Delta9DigitalBlocksPlugin
 */

defined('ABSPATH') || exit;

$requires = ['woocommerce', 'd9_blocks', 'taxonomy:product_mood'];
$track = ['shop-manager', 'site-owner'];
$doc = 'doc:theme/product-data';

// Product editor: no welcome popup, Meta Boxes area open.
$openEditor = [
	['wp_data' => ['core/preferences', 'set', 'core/edit-post', 'welcomeGuide', false]],
	['click' => '.components-modal__header button[aria-label="Close"]'],
	['click' => '.edit-post-meta-boxes-main__presenter > button[aria-expanded="false"]'],
];

// Open the Product details tab of the Product data box.
$detailsTab = [
	['scroll' => '#woocommerce-product-data'],
	['click' => '#woocommerce-product-data .wc_product_details_tab a'],
];

// Show the settings sidebar with only one taxonomy panel open.
$panel = static fn(string $taxonomy): array => [
	['wp_data' => ['core/interface', 'enableComplementaryArea', 'core', 'edit-post/document']],
	['wp_data' => ['core/preferences', 'set', 'core', 'openPanels', ['post-status', 'taxonomy-panel-' . $taxonomy]]],
	['wait' => 300],
];
$openPanel = '.interface-complementary-area .components-panel__body.is-opened:has(.editor-post-taxonomies__hierarchical-terms-list, .components-form-token-field)';

return [
	'id' => 'blocks',
	'label' => __('Products', 'd9-guides'),
	'version' => 1,
	'tours' => [
		[
			'id' => 'blocks.product-data.details',
			'version' => 1,
			'title' => __('Product details: colours, strength, label text', 'd9-guides'),
			'summary' => __('The Product details tab: what each field does and where it shows on the site.', 'd9-guides'),
			'minutes' => 4,
			'screen' => ['product'],
			'entry_url' => 'post-new.php?post_type=product',
			'capability' => 'edit_products',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc,
			'steps' => [
				[
					'title' => __('One product, one screen', 'd9-guides'),
					'content' => __('<p>Everything true of this product alone is entered on its edit screen: colours, strength, nutrition, label text.</p><p>Things several products share, such as what an ingredient does, are entered once on their own screens under <strong>Products</strong>.</p>', 'd9-guides'),
					'before' => $openEditor,
				],
				[
					'target' => '#woocommerce-product-data .wc_product_details_tab',
					'placement' => 'right',
					'title' => __('Product details', 'd9-guides'),
					'content' => __('This tab of the Product data box holds the fields in this tour. If you cannot see the box, open <strong>Meta Boxes</strong> at the bottom of the screen.', 'd9-guides'),
					'before' => $detailsTab,
				],
				[
					'target' => '#wc_product_details_panel .wp-picker-container',
					'placement' => 'right',
					'title' => __('Package colour and Accent colour', 'd9-guides'),
					'content' => __('<p><strong>Package colour</strong> is the card background, the product page background and the flavor picker card.</p><p><strong>Accent colour</strong> is the name, type line, mood label and chips on the card, and the text on the product page.</p><p>Click <em>Select Color</em>, then a brand swatch, or type a hex code.</p>', 'd9-guides'),
				],
				[
					'target' => '[name="_wc_product_type_line"]',
					'placement' => 'bottom',
					'title' => __('Type line', 'd9-guides'),
					'content' => __('The short line under the name on the card, for example "Sparkling Water".', 'd9-guides'),
				],
				[
					'target' => '[name="_yb_card_label"]',
					'placement' => 'bottom',
					'title' => __('Flavor picker label', 'd9-guides'),
					'content' => __('Optional. Leave it empty to use the product name. Fill it in when two products would look the same in the flavor picker.', 'd9-guides'),
				],
				[
					'target' => '#wc-product-active-table',
					'placement' => 'top',
					'title' => __('Strength: one row per cannabinoid', 'd9-guides'),
					'content' => __('<p>Enter each one as printed on the label, for example <strong>THC</strong> and <strong>5mg</strong>. <strong>Amounts are</strong> above sets per serving or per container.</p><p>The rows fill the round badge and dose line on the card, the Cana Facts list, and the Strength menu and pages. A strength that does not exist yet is created when you save.</p>', 'd9-guides'),
					'before' => [['scroll' => '#wc-product-active-table']],
				],
				[
					'target' => '#wc-product-active-add',
					'placement' => 'right',
					'title' => __('Add or remove a row', 'd9-guides'),
					'content' => __('<em>+ Add ingredient</em> adds a cannabinoid. The × at the end of a row removes it.', 'd9-guides'),
				],
				[
					'target' => '[name="_custom_product_benefits_text_field"]',
					'placement' => 'top',
					'title' => __('The Experience', 'd9-guides'),
					'content' => __('One benefit per line. Shown in <strong>The Experience</strong> tab on the product page.', 'd9-guides'),
					'before' => [['scroll' => '[name="_custom_product_benefits_text_field"]']],
				],
				[
					'target' => '[name="_custom_product_serving_size_text_field"]',
					'placement' => 'top',
					'title' => __('Label text', 'd9-guides'),
					'content' => __('Serving Size, Servings Per Container, Other Ingredients and Suggested Use, as printed on the label. Each prints under its own heading lower on the product page.', 'd9-guides'),
				],
				[
					'target' => '[name="_custom_product_nf_calories_text_field"]',
					'placement' => 'top',
					'title' => __('Nutrition facts', 'd9-guides'),
					'content' => __('Each line as printed on the label. They fill the <strong>Nutritional facts</strong> tab. Calories and Total Sugars also print on the card. Leave a line blank to hide it.', 'd9-guides'),
					'before' => [['scroll' => '[name="_custom_product_nf_calories_text_field"]']],
				],
				[
					'title' => __('Save, then check', 'd9-guides'),
					'content' => __('<p>Click <strong>Save</strong> and view the product. The card, the product page, the flavor picker and the mood and strength pages all update from these fields.</p>', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.sidebar',
			'version' => 1,
			'title' => __('Moods, ingredients, claims and categories', 'd9-guides'),
			'summary' => __('The panels in the product sidebar, and what each one changes on the site.', 'd9-guides'),
			'minutes' => 3,
			'screen' => ['product'],
			'entry_url' => 'post-new.php?post_type=product',
			'capability' => 'edit_products',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#a12-moods-and-feelings',
			'steps' => [
				[
					'title' => __('The sidebar panels', 'd9-guides'),
					'content' => __('Shared lists are ticked in the sidebar on the right. Each panel is one list; the items are managed under <strong>Products</strong> in the admin menu.', 'd9-guides'),
					'before' => array_slice($openEditor, 0, 2),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Moods', 'd9-guides'),
					'content' => __('<p>Tick the feelings that fit. The mood above them is ticked for you when you save.</p><p>They show as the mood label and chips on the card, the mood on the product page and flavor picker, and put the product on the mood pages and in the Shop menu.</p><p>Leave <em>Select the primary Mood</em> (from Yoast SEO) on the mood.</p>', 'd9-guides'),
					'before' => $panel('product_mood'),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Ingredients', 'd9-guides'),
					'content' => __('Tick each ingredient. The icon, name and benefit lines come from the ingredient itself (Products › Ingredients), so they read the same on every product.', 'd9-guides'),
					'before' => $panel('product_ingredient'),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Claims', 'd9-guides'),
					'content' => __('Tick each claim that applies. They print as a row of icons on the product page. Some ingredients add a claim for you, so you do not need to tick it.', 'd9-guides'),
					'before' => $panel('product_claim'),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Category', 'd9-guides'),
					'content' => __('The product format only, for example drinks or gummies. It decides the shop page, the flavor picker group and the can or pouch outline. Moods, strengths and needs have their own panels.', 'd9-guides'),
					'before' => $panel('product_cat'),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Tags: Shop by Need', 'd9-guides'),
					'content' => __('Type a need and pick it from the suggestions. Tagged products appear under Shop by Need in the menu and on the tag page.', 'd9-guides'),
					'before' => $panel('product_tag'),
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('Badges', 'd9-guides'),
					'content' => __('Best Seller, New and so on: the pill above the name on the card. Sold Out is added by itself when the product is out of stock.', 'd9-guides'),
					'before' => $panel('product_badge'),
					'after' => [['wp_data' => ['core/preferences', 'set', 'core', 'openPanels', ['post-status']]]],
				],
			],
		],
		[
			'id' => 'blocks.product-data.extras',
			'version' => 1,
			'title' => __('Description, pack sizes, card chips and images', 'd9-guides'),
			'summary' => __('The other boxes on a product.', 'd9-guides'),
			'minutes' => 2,
			'screen' => ['product'],
			'entry_url' => 'post-new.php?post_type=product',
			'capability' => 'edit_products',
			'requires' => ['woocommerce', 'd9_blocks'],
			'track' => $track,
			'docs_url' => $doc . '#a9-description',
			'steps' => [
				[
					'target' => '#postexcerpt',
					'placement' => 'top',
					'title' => __('Product short description', 'd9-guides'),
					'content' => __('This text fills the <strong>Description</strong> tab on the product page. Links, such as a link to the CoA, are kept.', 'd9-guides'),
					'before' => array_merge($openEditor, [['scroll' => '#postexcerpt']]),
				],
				[
					'target' => '#dropdown_pack_options',
					'placement' => 'top',
					'title' => __('Pack options', 'd9-guides'),
					'content' => __('<p>Each row is one choice in the size picker on the card and product page.</p><p><strong>Label</strong> is what shoppers see, <strong>Quantity</strong> is how many single units it is, <strong>Price</strong> is the total. Remove every row to hide the picker.</p>', 'd9-guides'),
					'before' => [['scroll' => '#dropdown_pack_options']],
				],
				[
					'target' => '#product_top_benefits',
					'placement' => 'top',
					'title' => __('Card chips', 'd9-guides'),
					'content' => __('Usually left empty: the card then shows the feelings ticked under Moods. Add rows only to override them, four at most.', 'd9-guides'),
					'before' => [['scroll' => '#product_top_benefits']],
				],
				[
					'target' => '.interface-complementary-area .editor-post-featured-image',
					'placement' => 'left',
					'title' => __('Product image', 'd9-guides'),
					'content' => __('The can or pouch on the card and product page. Click it to replace it.', 'd9-guides'),
					'before' => [
						['wp_data' => ['core/interface', 'enableComplementaryArea', 'core', 'edit-post/document']],
						['wp_data' => ['core/preferences', 'set', 'core', 'openPanels', ['post-status', 'featured-image']]],
						['wait' => 300],
					],
				],
				[
					'target' => '#woocommerce-product-images',
					'placement' => 'top',
					'title' => __('Product gallery', 'd9-guides'),
					'content' => __('More images, shown lower on the product page. Drag to reorder. Click <strong>Save</strong> when you are done.', 'd9-guides'),
					'before' => [['scroll' => '#woocommerce-product-images']],
				],
			],
		],
		[
			'id' => 'blocks.product-data.new-product',
			'version' => 1,
			'title' => __('Add a new product', 'd9-guides'),
			'summary' => __('The checklist for a new product. No code and no menu edit needed.', 'd9-guides'),
			'minutes' => 3,
			'screen' => ['product'],
			'entry_url' => 'post-new.php?post_type=product',
			'capability' => 'edit_products',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#part-c-new-product-checklist',
			'steps' => [
				[
					'title' => __('A new product, start to finish', 'd9-guides'),
					'content' => __('<p>Work down this list, then save once. The card, product page, flavor picker, mood and strength pages and the Shop menu pick the product up by themselves.</p><p>If an ingredient is new, add it first under Products › Ingredients with its icon and benefit lines.</p>', 'd9-guides'),
					'before' => $openEditor,
				],
				[
					'target' => 'canvas:.wp-block-post-title',
					'placement' => 'bottom',
					'title' => __('1. Name', 'd9-guides'),
					'content' => __('The flavor name as it should read on the card.', 'd9-guides'),
				],
				[
					'target' => '#_regular_price',
					'placement' => 'right',
					'title' => __('2. Price', 'd9-guides'),
					'content' => __('On the General tab. Pack sizes and their prices come later, in Pack options.', 'd9-guides'),
					'before' => [['scroll' => '#woocommerce-product-data'], ['click' => '#woocommerce-product-data .general_options a']],
				],
				[
					'target' => '#wc_product_details_panel',
					'placement' => 'top',
					'title' => __('3. Product details', 'd9-guides'),
					'content' => __('Colours, type line, one strength row per cannabinoid, The Experience, label text and nutrition lines. The <em>Product details</em> tour covers each field.', 'd9-guides'),
					'before' => $detailsTab,
				],
				[
					'target' => '#postexcerpt',
					'placement' => 'top',
					'title' => __('4. Short description', 'd9-guides'),
					'content' => __('The Description tab on the product page.', 'd9-guides'),
					'before' => [['scroll' => '#postexcerpt']],
				],
				[
					'target' => '#dropdown_pack_options',
					'placement' => 'top',
					'title' => __('5. Pack options', 'd9-guides'),
					'content' => __('One row per size in the picker.', 'd9-guides'),
					'before' => [['scroll' => '#dropdown_pack_options']],
				],
				[
					'target' => $openPanel,
					'placement' => 'left',
					'title' => __('6. Moods, Ingredients, Claims, Category', 'd9-guides'),
					'content' => __('Tick them in the sidebar panels, and Tags or Badges if needed. The <em>Moods, ingredients, claims and categories</em> tour covers each panel.', 'd9-guides'),
					'before' => $panel('product_mood'),
				],
				[
					'target' => '.interface-complementary-area .editor-post-featured-image',
					'placement' => 'left',
					'title' => __('7. Images', 'd9-guides'),
					'content' => __('The product image here, more images in Product gallery at the bottom of the screen.', 'd9-guides'),
					'before' => [
						['wp_data' => ['core/preferences', 'set', 'core', 'openPanels', ['post-status', 'featured-image']]],
						['wait' => 300],
					],
				],
				[
					'title' => __('8. Save, then check', 'd9-guides'),
					'content' => __('Click <strong>Save</strong> (or <strong>Publish</strong>), then open the product page and its category page and check the card, the flavor picker and the facts section.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.remove',
			'version' => 1,
			'title' => __('Copy, hide or remove a product', 'd9-guides'),
			'summary' => __('Duplicate a product to start a new one, mark it sold out, hide it or move it to the Trash.', 'd9-guides'),
			'minutes' => 2,
			'screen' => ['edit-product'],
			'entry_url' => 'edit.php?post_type=product',
			'capability' => 'edit_products',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#part-d-copy-hide-or-remove',
			'steps' => [
				[
					'title' => __('All products', 'd9-guides'),
					'content' => __('Copy, hide and remove all start from this list.', 'd9-guides'),
				],
				[
					'target' => '#the-list tr:first-child .row-title',
					'placement' => 'right',
					'title' => __('Point at a product', 'd9-guides'),
					'content' => __('Links appear under its name: <strong>Quick Edit</strong>, <strong>Trash</strong> and <strong>Duplicate</strong>.', 'd9-guides'),
				],
				[
					'target' => '#the-list tr:first-child .row-title',
					'placement' => 'right',
					'title' => __('Duplicate', 'd9-guides'),
					'content' => __('Makes a draft copy with every field, mood, ingredient, claim and image. Change what differs, check the SKU, then <strong>Publish</strong>. The badge is not copied.', 'd9-guides'),
				],
				[
					'target' => '#the-list tr:first-child .row-title',
					'placement' => 'right',
					'title' => __('Sold out for now', 'd9-guides'),
					'content' => __('<strong>Quick Edit</strong> &rarr; <strong>In stock?</strong> &rarr; Out of stock &rarr; <strong>Update</strong>. It stays listed and shows Sold Out.', 'd9-guides'),
				],
				[
					'target' => '#the-list tr:first-child .row-title',
					'placement' => 'right',
					'title' => __('Hide or remove', 'd9-guides'),
					'content' => __('<strong>Quick Edit</strong> &rarr; <strong>Status: Draft</strong> hides it but keeps it. <strong>Trash</strong> removes it; it can be restored from the Trash for 30 days. Past orders are not affected.', 'd9-guides'),
				],
				[
					'target' => '.subsubsub',
					'placement' => 'bottom',
					'title' => __('The Trash', 'd9-guides'),
					'content' => __('Trashed products are listed under <strong>Trash</strong>. Point at one and click <strong>Restore</strong>, then publish it again.', 'd9-guides'),
				],
				[
					'title' => __('Then add a redirect', 'd9-guides'),
					'content' => __('A hidden or trashed product\'s page stops working. If it was linked anywhere, send its address to the category page in Tools &rarr; Redirection.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.ingredients',
			'version' => 2,
			'changelog' => [2 => __('Added the Delete step', 'd9-guides')],
			'title' => __('Ingredients: icon, benefit lines, claim', 'd9-guides'),
			'summary' => __('Add an ingredient once and reuse it on every product that contains it.', 'd9-guides'),
			'minutes' => 2,
			'screen' => ['edit-product_ingredient'],
			'entry_url' => 'edit-tags.php?taxonomy=product_ingredient&post_type=product',
			'capability' => 'manage_product_terms',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#b2-add-or-edit-an-ingredient',
			'steps' => [
				[
					'title' => __('Ingredients', 'd9-guides'),
					'content' => __('Each ingredient is entered once here. Tick it on a product and its name, icon and benefit lines appear on that product. A change here updates every product that has it.', 'd9-guides'),
				],
				[
					'target' => '#addtag #tag-name',
					'placement' => 'right',
					'title' => __('Name', 'd9-guides'),
					'content' => __('As it should read on the card and the product page.', 'd9-guides'),
				],
				[
					'target' => '#addtag .wc-term-icon-pick',
					'placement' => 'right',
					'title' => __('Icon', 'd9-guides'),
					'content' => __('<em>Choose icon</em> opens the Media Library: upload an SVG or pick one, then <em>Select</em>. Shown next to the name on the card.', 'd9-guides'),
				],
				[
					'target' => '#addtag [name="wc_term_adds_claim"]',
					'placement' => 'right',
					'title' => __('Adds claim', 'd9-guides'),
					'content' => __('Optional. Every product with this ingredient then shows that claim\'s icon without anyone ticking it.', 'd9-guides'),
				],
				[
					'target' => '#addtag [name="wc_term_benefits"]',
					'placement' => 'right',
					'title' => __('Benefit lines', 'd9-guides'),
					'content' => __('One per line. Listed under the ingredient on every product page that has it. Use approved wording only.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Edit an existing ingredient', 'd9-guides'),
					'content' => __('Click a name to change it, then <strong>Update</strong>.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Delete an ingredient', 'd9-guides'),
					'content' => __('Point at a row and click <strong>Delete</strong>. It comes off every product at once and can\'t be undone. The <strong>Count</strong> column shows how many products have it.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.strengths',
			'version' => 2,
			'changelog' => [2 => __('Added the Retire a strength step', 'd9-guides')],
			'title' => __('Strengths', 'd9-guides'),
			'summary' => __('The list builds itself from products. Here you set benefit lines and the menu order.', 'd9-guides'),
			'minutes' => 1,
			'screen' => ['edit-product_cannabinoid'],
			'entry_url' => 'edit-tags.php?taxonomy=product_cannabinoid&post_type=product',
			'capability' => 'manage_product_terms',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#b3-change-what-a-cannabinoid-does-strength-benefit-lines',
			'steps' => [
				[
					'title' => __('Do not add strengths here', 'd9-guides'),
					'content' => __('This list is built from the strength rows on products. Type "CBG, 10mg" on a product and CBG and 10mg CBG appear here, with a page and a menu entry.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Benefit lines', 'd9-guides'),
					'content' => __('Click a cannabinoid (THC, CBD, CBG, CBN) to edit its benefit lines. They print under it in the Cana Facts list on every product that contains it.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Menu order', 'd9-guides'),
					'content' => __('Drag rows up or down to set the order of the Strength list in the Shop menu.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Retire a strength', 'd9-guides'),
					'content' => __('Don\'t delete a strength that products still use: saving one of them brings it back. Click its <strong>Count</strong> to list those products, remove the row on each, then it leaves the menu by itself.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.moods',
			'version' => 2,
			'changelog' => [2 => __('Added the Delete step', 'd9-guides')],
			'title' => __('Moods and feelings', 'd9-guides'),
			'summary' => __('Rename a feeling, add one, and set the order of the Shop menu.', 'd9-guides'),
			'minutes' => 2,
			'screen' => ['edit-product_mood'],
			'entry_url' => 'edit-tags.php?taxonomy=product_mood&post_type=product',
			'capability' => 'manage_product_terms',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#b4-rename-add-or-reorder-moods-and-feelings',
			'steps' => [
				[
					'title' => __('Moods', 'd9-guides'),
					'content' => __('The moods, with the feelings under each. Each one is a page on the site and an entry in the Shop menu, shown once a product has it.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Rename', 'd9-guides'),
					'content' => __('Click a name, change <strong>Name</strong>, then <strong>Update</strong>. The new name shows everywhere at once.', 'd9-guides'),
				],
				[
					'target' => '#addtag #tag-slug',
					'placement' => 'right',
					'title' => __('Leave the slug alone', 'd9-guides'),
					'content' => __('The slug is the page address. Changing it breaks existing links unless a redirect is added.', 'd9-guides'),
				],
				[
					'target' => '#addtag #parent',
					'placement' => 'right',
					'title' => __('A new feeling goes under a mood', 'd9-guides'),
					'content' => __('Fill in the name and choose its mood as the <strong>Parent</strong>, then <strong>Add New Mood</strong>.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Drag to reorder', 'd9-guides'),
					'content' => __('Drag a row up or down. The Shop menu, the footer and the chips on product cards follow this order.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Delete a mood or feeling', 'd9-guides'),
					'content' => __('Point at a row and click <strong>Delete</strong>. It comes off every product and its page stops working, so add a redirect in Tools &rarr; Redirection. Before deleting a mood, move its feelings under another mood.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.claims',
			'version' => 3,
			'changelog' => [2 => __('Icons can be dragged into order', 'd9-guides'), 3 => __('Added the Delete step', 'd9-guides')],
			'title' => __('Claims and their icons', 'd9-guides'),
			'summary' => __('The icon row on the product page: names, icons and order.', 'd9-guides'),
			'minutes' => 1,
			'screen' => ['edit-product_claim'],
			'entry_url' => 'edit-tags.php?taxonomy=product_claim&post_type=product',
			'capability' => 'manage_product_terms',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#b5-change-a-claims-name-icon-or-order',
			'steps' => [
				[
					'title' => __('Claims', 'd9-guides'),
					'content' => __('Each claim is an icon and a name, shown in the claims row on the product page. Tick claims on the product, or let an ingredient add one.', 'd9-guides'),
				],
				[
					'target' => '#addtag .wc-term-icon-pick',
					'placement' => 'right',
					'title' => __('Icon', 'd9-guides'),
					'content' => __('Upload or pick an SVG. Black line art on a see-through background matches the other icons. A claim without an icon prints its name only.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Change an icon', 'd9-guides'),
					'content' => __('Click a claim, choose a new icon, <strong>Update</strong>. Every product page with that claim changes.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Drag to reorder', 'd9-guides'),
					'content' => __('Drag a row up or down to set the order of the icons. Every product page follows it.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Delete a claim', 'd9-guides'),
					'content' => __('Point at a row and click <strong>Delete</strong>. Its icon goes from every product page and ingredients stop adding it. It can\'t be undone.', 'd9-guides'),
				],
			],
		],
		[
			'id' => 'blocks.product-data.tags',
			'version' => 2,
			'changelog' => [2 => __('Added the Delete step', 'd9-guides')],
			'title' => __('Shop by Need (tags)', 'd9-guides'),
			'summary' => __('Add a need and put it in the Shop menu.', 'd9-guides'),
			'minutes' => 1,
			'screen' => ['edit-product_tag'],
			'entry_url' => 'edit-tags.php?taxonomy=product_tag&post_type=product',
			'capability' => 'manage_product_terms',
			'requires' => $requires,
			'track' => $track,
			'docs_url' => $doc . '#b6-add-a-shop-by-need-tag',
			'steps' => [
				[
					'target' => '#addtag #tag-name',
					'placement' => 'right',
					'title' => __('Name of the need', 'd9-guides'),
					'content' => __('As it should read in the menu, then <strong>Add new tag</strong>.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Shown once a product has it', 'd9-guides'),
					'content' => __('A tag appears under Shop by Need when at least one product has it. Add it to products in the Tags panel of the product sidebar.', 'd9-guides'),
				],
				[
					'title' => __('Its page', 'd9-guides'),
					'content' => __('Each tag also gets a page listing its products. Renaming a tag renames it everywhere; leave its slug alone.', 'd9-guides'),
				],
				[
					'target' => '#the-list',
					'placement' => 'left',
					'title' => __('Delete a tag', 'd9-guides'),
					'content' => __('Point at a row and click <strong>Delete</strong>. It leaves Shop by Need and every product. Its page stops working, so add a redirect in Tools &rarr; Redirection.', 'd9-guides'),
				],
			],
		],
	],
];
