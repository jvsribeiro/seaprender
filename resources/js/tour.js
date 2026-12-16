import { prefersStillness } from './accessibility';

// Alpine component of the guided tour.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('guidedTour', ({ steps, autostart }) => ({
        steps,
        index: 0,
        open: false,
        spot: false,
        spotStyle: '',
        cardStyle: '',
        returnFocus: null,

        init() {
            // Who comes through the link of an activity goes straight to it. The tour waits for another visit.
            if (autostart && ! window.location.hash) {
                // Wait for the page to settle so the highlighted elements are in place.
                setTimeout(() => this.start(), 500);
            }
        },

        get step() {
            return this.steps[this.index] ?? { title: '', text: '', target: null };
        },

        start() {
            if (this.open || this.steps.length === 0) {
                return;
            }

            // A tab the teacher turned off is not on the page, so the tour does not talk about it.
            this.steps = steps.filter(({ target }) => ! target?.includes('"tab-') || document.querySelector(target));
            this.returnFocus = document.activeElement;
            this.index = 0;
            this.open = true;
            this.show();
        },

        next() {
            if (this.index >= this.steps.length - 1) {
                this.finish();

                return;
            }

            this.index++;
            this.show();
        },

        back() {
            if (this.index > 0) {
                this.index--;
                this.show();
            }
        },

        finish() {
            this.open = false;
            this.spot = false;
            this.$wire.finish();
            this.returnFocus?.focus?.();
        },

        /** The first visible element that matches the step. Hidden ones (a closed mobile menu) do not count. */
        target() {
            if (!this.step.target) {
                return null;
            }

            return [...document.querySelectorAll(this.step.target)].find((element) => element.getClientRects().length > 0) ?? null;
        },

        show() {
            const element = this.target();
            const calm = prefersStillness();

            element?.scrollIntoView({ block: 'center', inline: 'center', behavior: calm ? 'auto' : 'smooth' });

            this.$nextTick(() => {
                this.place();
                setTimeout(() => this.place(), 350);
            });
        },

        place() {
            const element = this.target();
            const card = this.$refs.card;

            if (!element || !card) {
                this.spot = false;
                this.cardStyle = '';

                return;
            }

            const box = element.getBoundingClientRect();
            const pad = 6;
            const gap = 14;
            const edge = 12;
            const width = window.innerWidth;
            const height = window.innerHeight;

            this.spot = true;
            this.spotStyle = `top:${box.top - pad}px;left:${box.left - pad}px;width:${box.width + pad * 2}px;height:${box.height + pad * 2}px`;

            if (width < 640) {
                // On phones the card docks to the half of the screen the target is not in.
                this.cardStyle = box.top + box.height / 2 > height / 2
                    ? `top:${edge}px;left:${edge}px;right:${edge}px`
                    : `bottom:${edge}px;left:${edge}px;right:${edge}px`;

                return;
            }

            const cardWidth = card.offsetWidth;
            const cardHeight = card.offsetHeight;
            const clamp = (value, min, max) => Math.max(min, Math.min(value, max));
            const left = clamp(box.left, edge, width - cardWidth - edge);
            const top = clamp(box.top, edge, height - cardHeight - edge);

            if (box.bottom + gap + cardHeight <= height - edge) {
                this.cardStyle = `top:${box.bottom + gap}px;left:${left}px`;
            } else if (box.top - gap - cardHeight >= edge) {
                this.cardStyle = `top:${box.top - gap - cardHeight}px;left:${left}px`;
            } else if (box.right + gap + cardWidth <= width - edge) {
                this.cardStyle = `top:${top}px;left:${box.right + gap}px`;
            } else if (box.left - gap - cardWidth >= edge) {
                this.cardStyle = `top:${top}px;left:${box.left - gap - cardWidth}px`;
            } else {
                this.cardStyle = '';
            }
        },
    }));
});
