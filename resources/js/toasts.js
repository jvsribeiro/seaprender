// The messages in the corner of every page, and the links a teacher copies to paste outside the app.

const NOTICE_DURATION = 10000;

/**
 * The clipboard of the browser only exists on https and on localhost. The older command covers the other addresses.
 */
async function writeToClipboard(text) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const focused = document.activeElement;
        const field = document.createElement('textarea');

        field.value = text;
        field.readOnly = true;
        field.className = 'sr-only';
        document.body.append(field);
        field.select();

        const copied = document.execCommand('copy');

        field.remove();
        focused?.focus({ preventScroll: true });

        return copied;
    }
}

document.addEventListener('alpine:init', () => {
    /**
     * A notice goes away by itself. The link of an activity stays until the teacher copies it or closes the card,
     * and takes the focus, because the form that published the activity is already gone.
     */
    window.Alpine.data('toasts', (first) => ({
        notices: [],
        share: null,

        init() {
            if (first) {
                this.add(first);

                // The back button of the browser brings the page as it was left, and the message would show up again.
                window.Alpine.mutateDom(() => this.$el.setAttribute('x-data', 'toasts(null)'));
            }
        },

        add({ message, link = null, byHand = false }) {
            if (link) {
                this.share = { message, link, byHand };
                this.focus(byHand ? 'address' : 'copy');

                return;
            }

            const id = Date.now() + Math.random();

            this.notices.push({ id, message });
            window.setTimeout(() => {
                this.notices = this.notices.filter((notice) => notice.id !== id);
            }, NOTICE_DURATION);
        },

        async copyShared() {
            if (await this.$copyLink(this.share.link)) {
                this.closeShare();
            }
        },

        closeShare() {
            this.share = null;
            document.getElementById('conteudo')?.focus({ preventScroll: true });
        },

        // Alpine draws the card on the next tick, and only what is on the page can take the focus.
        focus(ref) {
            this.$nextTick(() => window.requestAnimationFrame(() => this.$refs[ref]?.focus({ preventScroll: true })));
        },
    }));

    /**
     * Every "Copiar link" button: $copyLink('https://…'). When the browser refuses to copy, the address shows up
     * selected in the corner, for the person to copy by hand.
     */
    window.Alpine.magic('copyLink', () => async (link) => {
        const copied = await writeToClipboard(link);

        window.dispatchEvent(new CustomEvent('toast', {
            detail: copied
                ? { message: 'Link copiado. Agora é só colar no Teams.' }
                : { message: 'Copie o link abaixo', link, byHand: true },
        }));

        return copied;
    });
});
