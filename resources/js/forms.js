// Alpine components of the classroom forms.

// Input types that put text in a field without the student typing it.
const PASTE_INPUTS = ['insertFromPaste', 'insertFromPasteAsQuotation', 'insertFromDrop', 'insertFromYank'];

document.addEventListener('alpine:init', () => {
    /**
     * Text answer that only accepts typing.
     *
     * Pasting, dropping, copying, cutting and the context menu are blocked in the field. The number of
     * characters typed and of paste attempts blocked goes to the server with the answer, so the teacher
     * gets a "possible paste" hint. No web page can make pasting impossible: the server treats these
     * counters as a hint and never as proof. Forms where the teacher allowed pasting use freeText instead.
     */
    window.Alpine.data('typedOnly', (index) => ({
        typed: 0,
        blocked: 0,
        length: 0,
        notice: false,
        noticeTimer: null,

        init() {
            this.length = this.$root.querySelector('textarea')?.value.length ?? 0;
        },

        destroy() {
            clearTimeout(this.noticeTimer);
        },

        field: {
            ['@paste.prevent']() {
                this.refuse(true);
            },
            ['@drop.prevent']() {
                this.refuse(true);
            },
            ['@copy.prevent']() {
                this.refuse(false);
            },
            ['@cut.prevent']() {
                this.refuse(false);
            },
            ['@contextmenu.prevent']() {
                this.refuse(false);
            },
            ['@beforeinput'](event) {
                if (PASTE_INPUTS.includes(event.inputType)) {
                    event.preventDefault();
                    this.refuse(true);
                }
            },
            ['@input'](event) {
                this.count(event);
            },
        },

        /**
         * Count what was typed. Predictive keyboards and dictation insert whole words at once,
         * so the count follows the inserted text and not the number of key presses.
         */
        count(event) {
            const length = event.target.value.length;
            const grown = length - this.length;
            const type = event.inputType;

            this.length = length;

            // Events without an input type come from older browsers: only what the browser itself fired counts.
            const inserted = type
                ? type.startsWith('insert') && !PASTE_INPUTS.includes(type)
                : event.isTrusted && grown > 0;

            if (inserted) {
                this.typed += Math.max(event.data?.length ?? 0, grown, 1);
                this.$wire.$set(`typing.${index}.typed`, this.typed, false);
            }
        },

        refuse(pasteAttempt) {
            if (pasteAttempt) {
                this.blocked += 1;
                this.$wire.$set(`typing.${index}.blocked`, this.blocked, false);
            }

            this.notice = true;

            clearTimeout(this.noticeTimer);
            this.noticeTimer = setTimeout(() => {
                this.notice = false;
            }, 4000);
        },
    }));

    /**
     * File answer. The size is checked before the upload starts, so nobody waits for a file the server would
     * refuse. The server checks size and type again, and a file it refuses also leaves the field.
     */
    window.Alpine.data('fileAnswer', (index, maxKilobytes) => ({
        tooBig: '',

        guard: {
            ['@change.capture'](event) {
                const file = event.target.files?.[0];

                this.tooBig = file && file.size > maxKilobytes * 1024 ? file.name : '';

                if (this.tooBig) {
                    event.stopPropagation();
                    this.clear();
                }
            },
            ['@file-refused.window'](event) {
                if (event.detail.index === index) {
                    this.clear();
                }
            },
        },

        clear() {
            this.$root.querySelector('input[type="file"]').value = '';
        },
    }));

    /**
     * Text answer of a form where the teacher allowed pasting: nothing is blocked or counted,
     * the field only shows how many characters it holds.
     */
    window.Alpine.data('freeText', () => ({
        length: 0,

        init() {
            this.length = this.$root.querySelector('textarea')?.value.length ?? 0;
        },

        field: {
            ['@input'](event) {
                this.length = event.target.value.length;
            },
        },
    }));
});
