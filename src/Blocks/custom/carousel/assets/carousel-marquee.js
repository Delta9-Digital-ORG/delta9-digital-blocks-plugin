/**
 * Infinite scroll ("marquee") mode for the Carousel block.
 *
 * The slides drift sideways at a steady speed and wrap seamlessly: the original slides are
 * followed by inert, aria-hidden copies, and the track's offset wraps every time a full set has
 * scrolled past. Layout (slide widths, gap) is pure CSS, so nothing moves when this boots.
 *
 * - Mouse hover or keyboard focus inside the carousel eases the drift to a stop.
 * - The prev/next arrows step one slide (snapping to slide edges) and work while paused.
 * - Slides can be dragged sideways with a mouse or finger; vertical page scrolling is untouched.
 * - prefers-reduced-motion: no drift at all, arrows and dragging still work.
 * - Off screen the animation loop stops.
 */
const EASE_MS = 300; // How quickly the drift eases in and out (hover, focus).
const NUDGE_MS = 140; // Time constant of an arrow step (exponential ease-out).
const DRAG_THRESHOLD = 6; // px of horizontal movement before a press becomes a drag.

export class CarouselMarquee {
	constructor(options) {
		this.element = options.element;
		this.nextSelector = options.nextElement;
		this.prevSelector = options.prevElement;
		this.eventName = options.eventName;

		this.offset = 0;
		this.factor = 0;
		this.nudge = 0;
		this.setWidth = 0;
		this.stepWidth = 0;
		this.clones = [];
		this.frame = null;
		this.lastTime = null;
		this.visible = false;
		this.hovering = false;
		this.focused = false;
		this.drag = null;
		this.suppressClick = false;

		this.tick = this.tick.bind(this);
	}

	init() {
		const { element } = this;

		this.track = element.querySelector(':scope > .swiper-wrapper');

		if (!this.track) {
			return;
		}

		this.items = [...this.track.children].filter((child) => child.classList.contains('js-block-carousel-item'));

		if (!this.items.length) {
			return;
		}

		this.secondsPerSlide = parseFloat(element.dataset.marqueeSpeed) || 6;
		this.reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

		this.build();
		this.bindControls();
		this.bindPause();
		this.bindDrag();
		this.observe();

		element.classList.add('is-marquee-ready');
		window.dispatchEvent(this.eventName);
	}

	// Clone enough full sets that the track always covers the visible area plus one set.
	build() {
		this.clones.forEach((clone) => clone.remove());
		this.clones = [];

		const first = this.items[0];
		const last = this.items[this.items.length - 1];
		const gap = parseFloat(getComputedStyle(this.track).columnGap) || 0;
		const originalWidth = (last.offsetLeft + last.offsetWidth + gap) - first.offsetLeft;

		if (originalWidth <= 0) {
			return;
		}

		// The section may let slides bleed past the carousel box, so cover the whole viewport.
		const coverage = Math.max(this.element.clientWidth, document.documentElement.clientWidth);
		const copies = Math.max(1, Math.ceil(coverage / originalWidth));

		for (let copy = 0; copy < copies; copy++) {
			this.items.forEach((item) => {
				const clone = item.cloneNode(true);

				clone.classList.add('is-marquee-clone');
				clone.setAttribute('aria-hidden', 'true');
				clone.inert = true;
				clone.querySelectorAll('[id]').forEach((node) => node.removeAttribute('id'));
				clone.removeAttribute('id');

				this.track.appendChild(clone);
				this.clones.push(clone);
			});
		}

		this.measure();
	}

	measure() {
		const [first, second] = this.items;

		this.setWidth = this.clones[0].offsetLeft - first.offsetLeft;
		this.stepWidth = second ? second.offsetLeft - first.offsetLeft : this.setWidth;
		this.width = this.element.clientWidth;
		this.viewport = document.documentElement.clientWidth;
		this.wrap();
		this.render();
	}

	bindControls() {
		const scope = this.element.closest('.block-carousel-wrapper') || this.element;

		scope.querySelectorAll(this.nextSelector).forEach((button) => {
			button.addEventListener('click', () => this.step(1));
		});

		scope.querySelectorAll(this.prevSelector).forEach((button) => {
			button.addEventListener('click', () => this.step(-1));
		});
	}

	// Move one slide, landing on a slide edge. Repeated clicks queue up.
	step(direction) {
		if (!this.stepWidth) {
			return;
		}

		const target = this.offset + this.nudge;
		const index = direction > 0 ?
			Math.floor((target / this.stepWidth) + 0.01) + 1 :
			Math.ceil((target / this.stepWidth) - 0.01) - 1;

		this.nudge = (index * this.stepWidth) - this.offset;
		this.start();
	}

	bindPause() {
		const { element } = this;

		// Mouse only: a tap would otherwise leave the strip "hovered" (paused) until the next tap elsewhere.
		element.addEventListener('pointerenter', (event) => {
			if (event.pointerType === 'mouse') {
				this.hovering = true;
			}
		});

		element.addEventListener('pointerleave', (event) => {
			if (event.pointerType === 'mouse') {
				this.hovering = false;
				this.start();
			}
		});

		// Keyboard focus only: a clicked arrow keeps focus, and that must not stop the drift.
		element.addEventListener('focusin', (event) => {
			if (event.target.matches?.(':focus-visible')) {
				this.focused = true;
			}
		});

		element.addEventListener('focusout', (event) => {
			if (!element.contains(event.relatedTarget)) {
				this.focused = false;
				this.start();
			}
		});

		this.reducedMotion.addEventListener?.('change', () => this.start());
	}

	bindDrag() {
		const { track } = this;

		track.addEventListener('pointerdown', (event) => {
			if (event.button !== 0) {
				return;
			}

			this.drag = { id: event.pointerId, startX: event.clientX, startY: event.clientY, lastX: event.clientX, active: false };
		});

		track.addEventListener('pointermove', (event) => {
			const { drag } = this;

			if (!drag || drag.id !== event.pointerId) {
				return;
			}

			if (!drag.active) {
				const dx = Math.abs(event.clientX - drag.startX);
				const dy = Math.abs(event.clientY - drag.startY);

				if (dy > dx && dy > DRAG_THRESHOLD) {
					this.drag = null;
					return;
				}

				if (dx < DRAG_THRESHOLD) {
					return;
				}

				drag.active = true;
				track.setPointerCapture?.(event.pointerId);
				this.element.classList.add('is-dragging');
			}

			this.offset -= event.clientX - drag.lastX;
			this.nudge = 0;
			drag.lastX = event.clientX;
			this.wrap();
			this.render();
		});

		const end = (event) => {
			const { drag } = this;

			if (!drag || drag.id !== event.pointerId) {
				return;
			}

			if (drag.active) {
				this.suppressClick = true;
				this.element.classList.remove('is-dragging');
				setTimeout(() => {
					this.suppressClick = false;
				}, 0);
			}

			this.drag = null;
			this.start();
		};

		track.addEventListener('pointerup', end);
		track.addEventListener('pointercancel', end);

		// A drag that ends on a link must not follow it.
		track.addEventListener('click', (event) => {
			if (this.suppressClick) {
				event.preventDefault();
				event.stopPropagation();
			}
		}, true);

		track.addEventListener('dragstart', (event) => event.preventDefault());
	}

	observe() {
		if ('IntersectionObserver' in window) {
			new IntersectionObserver(([entry]) => {
				this.visible = entry.isIntersecting;

				if (this.visible) {
					this.start();
				}
			}).observe(this.element);
		} else {
			this.visible = true;
			this.start();
		}

		// Slide widths follow the carousel's width; the number of copies follows the viewport's.
		let pending = null;
		const resize = () => {
			cancelAnimationFrame(pending);
			pending = requestAnimationFrame(() => {
				if (this.element.clientWidth !== this.width || document.documentElement.clientWidth !== this.viewport) {
					this.build();
				}
			});
		};

		window.addEventListener('resize', resize);

		if ('ResizeObserver' in window) {
			new ResizeObserver(resize).observe(this.element);
		}
	}

	paused() {
		return this.hovering || this.focused || Boolean(this.drag?.active) || this.reducedMotion.matches;
	}

	start() {
		if (this.frame === null && this.visible) {
			this.lastTime = null;
			this.frame = requestAnimationFrame(this.tick);
		}
	}

	tick(now) {
		this.frame = null;

		// Cap the step so a background tab or a long frame doesn't jump the strip.
		const dt = this.lastTime === null ? 16 : Math.min(now - this.lastTime, 64);

		this.lastTime = now;

		const target = this.paused() ? 0 : 1;

		this.factor += (target - this.factor) * Math.min(1, dt / EASE_MS);

		if (Math.abs(target - this.factor) < 0.001) {
			this.factor = target;
		}

		const speed = this.stepWidth / (this.secondsPerSlide * 1000); // px per ms.

		this.offset += speed * this.factor * dt;

		if (this.nudge) {
			const move = this.nudge * Math.min(1, dt / NUDGE_MS);

			this.offset += move;
			this.nudge -= move;

			if (Math.abs(this.nudge) < 0.5) {
				this.offset += this.nudge;
				this.nudge = 0;
			}
		}

		this.wrap();
		this.render();

		// Keep running while moving; stop when fully paused and settled (restarted by events).
		if (this.visible && (this.factor > 0 || this.nudge || target > 0)) {
			this.frame = requestAnimationFrame(this.tick);
		}
	}

	wrap() {
		if (this.setWidth > 0) {
			this.offset = ((this.offset % this.setWidth) + this.setWidth) % this.setWidth;
		}
	}

	render() {
		this.track.style.transform = `translate3d(${-this.offset}px, 0, 0)`;
	}
}
