import React from 'react';
import { __ } from '@wordpress/i18n';

// Figma row bands and row gap — must match product-gallery-grid.php.
const BAND_HEIGHTS = [218, 143, 215];
const ROW_GAP = 32;

// Height of the grid's 670-wide footprint for a given image count: three
// bands per full group of four, two for a trailing one or two, three for a
// trailing three.
const gridHeight = (count) => {
	const remainder = count % 4;
	const rows = Math.floor(count / 4) * 3 + (remainder === 3 ? 3 : remainder ? 2 : 0);

	let height = ROW_GAP * (rows - 1);
	for (let row = 0; row < rows; row++) {
		height += BAND_HEIGHTS[row % 3];
	}

	return height;
};

// Editor preview — placeholder tiles in the same grid the frontend uses.
// The real images resolve server-side from the current product's WC
// gallery, and this block's main editing surface (the shared description/
// nutrition pattern) has no product context to fetch from. With no cap set
// (0, the default) it previews a typical four-photo gallery.
export const ProductGalleryGridEditor = ({ attributes }) => {
	const maxImages = attributes.productGalleryGridMaxImages ?? 0;
	const count = maxImages > 0 ? maxImages : 4;

	return (
		<div
			className='yb-product-gallery-grid'
			data-count={count}
			style={{ '--yb-product-gallery-grid-ratio': `670 / ${gridHeight(count)}` }}
		>
			{Array.from({ length: count }, (_, index) => (
				<figure key={index} className='yb-product-gallery-grid__item yb-product-gallery-grid__item--placeholder'>
					{index === 0 &&
						<span className='yb-product-gallery-grid__placeholderLabel'>
							{__('Product gallery photos', 'delta9-digital-blocks-plugin')}
						</span>
					}
				</figure>
			))}
		</div>
	);
};
