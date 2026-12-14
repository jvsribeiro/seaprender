// Alpine components of the corner of every page: the points chip and the bell.
document.addEventListener('alpine:init', () => {
    // Shows "+N" over the points chip when the balance grows, whether the points came from this page or from the teacher.
    window.Alpine.data('pointsChip', () => ({
        gain: 0,
        last: 0,
        observer: null,
        timer: null,

        init() {
            this.last = Number(this.$el.dataset.total);
            this.observer = new MutationObserver(() => {
                const total = Number(this.$el.dataset.total);

                if (total > this.last) {
                    this.gain = total - this.last;
                    window.clearTimeout(this.timer);
                    this.timer = window.setTimeout(() => {
                        this.gain = 0;
                    }, 2400);
                }

                this.last = total;
            });
            this.observer.observe(this.$el, { attributeFilter: ['data-total'] });
        },

        destroy() {
            this.observer?.disconnect();
            window.clearTimeout(this.timer);
        },
    }));
});
