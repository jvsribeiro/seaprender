// Alpine components of the classroom mural.
document.addEventListener('alpine:init', () => {
    /**
     * Opens the post a link points to, such as …/turmas/3#post-12, and marks it, since the mural has others around
     * it. Older posts are on other pages of the mural, so the server turns to the right one first.
     */
    window.Alpine.data('muralLinks', () => ({
        linked: null,

        init() {
            this.openLinkedPost();
        },

        async openLinkedPost() {
            const id = Number(window.location.hash.match(/^#post-(\d+)$/)?.[1]);

            if (! id) {
                return;
            }

            if (! document.getElementById(`post-${id}`)) {
                await this.$wire.openPost(id);
            }

            this.linked = id;
            this.$nextTick(() => {
                const post = document.getElementById(`post-${id}`);

                post?.focus({ preventScroll: true });
                post?.scrollIntoView();

                // The link did its job. Left in the address, it would open the post again whenever the person comes
                // back to the mural from another tab of the class.
                window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
            });
        },
    }));

    /**
     * Review cards. The round happens in the browser: the student turns a card and says whether the answer was
     * known. Only a round through the whole deck goes to the server. Going again over the missed cards is practice.
     */
    window.Alpine.data('reviewCards', () => ({
        cards: [],
        stage: 'start',
        queue: [],
        position: 0,
        missed: [],
        flipped: false,
        turning: false,
        wholeDeck: true,

        init() {
            this.cards = JSON.parse(this.$root.dataset.cards);
        },

        get card() {
            return this.cards[this.queue[this.position]] ?? { front: '', back: '' };
        },

        start(only = null) {
            this.wholeDeck = only === null;
            this.queue = only === null ? this.cards.map((_, index) => index) : [...only];
            this.missed = [];
            this.position = 0;
            this.stage = 'card';
            this.showFront();
        },

        flip() {
            this.turning = true;
            this.flipped = ! this.flipped;
            this.focus('card');
        },

        // The next card appears already facing front. Turning it back would show its answer halfway.
        showFront() {
            this.turning = false;
            this.flipped = false;
            this.focus('card');
        },

        answer(known) {
            if (! known) {
                this.missed.push(this.queue[this.position]);
            }

            if (this.position + 1 < this.queue.length) {
                this.position += 1;
                this.showFront();

                return;
            }

            this.stage = 'end';
            this.focus('end');

            if (this.wholeDeck && this.$root.dataset.recorded === 'true') {
                this.$wire.finish([...this.missed]);
            }
        },

        // Alpine shows the next stage on the following frame, and an element still hidden cannot take the focus.
        focus(ref) {
            this.$nextTick(() => window.requestAnimationFrame(() => this.$refs[ref]?.focus({ preventScroll: true })));
        },
    }));
});
