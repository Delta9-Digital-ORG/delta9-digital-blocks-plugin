import domReady from '@wordpress/dom-ready';
import manifest from '../manifest.json';

domReady(async () => {
	const { blockJsClass, blockName } = manifest;

	const selector = `.${blockJsClass}`;
	const elements = document.querySelectorAll(selector);

	if (!elements.length) {
		return;
	}

	const eventName = new CustomEvent('carouselInit');

	const isMarquee = (element) => element.dataset.carouselMarquee === 'true';
	const marquees = [...elements].filter(isMarquee);
	const sliders = [...elements].filter((element) => !isMarquee(element));

	const options = (element) => ({
		element,
		blockClass: `block-${blockName}`,
		nextElement: `${selector}-next-arrow`,
		prevElement: `${selector}-prev-arrow`,
		paginationElement: `${selector}-pagination`,
		eventName,
	});

	// Infinite scroll carousels don't use Swiper, so pages with only those skip loading it.
	if (marquees.length) {
		const { CarouselMarquee } = await import('./carousel-marquee');

		marquees.forEach((element) => new CarouselMarquee(options(element)).init());
	}

	if (sliders.length) {
		const { CarouselSlider } = await import('./carousel-slider');

		sliders.forEach((element) => new CarouselSlider(options(element)).init());
	}
});
