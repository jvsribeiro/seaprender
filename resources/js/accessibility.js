// Accessibility menu, reading aloud and the care VLibras needs on a site that changes pages without reloading.
// Plain JavaScript with events on the document: the access pages have no Alpine, and Livewire swaps the whole body on
// every navigation. The choices themselves live in components/accessibility/head.blade.php, which runs before this file.
const choices = window.zeraFaseAccessibility;
const speech = window.speechSynthesis;

const find = (selector, root = document) => root.querySelector(selector);

/** Whether the person asked for a still page, in this menu or in the system. */
export function prefersStillness() {
    return document.documentElement.hasAttribute('data-a11y-still') || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

// --- Menu ---------------------------------------------------------------------------------------------------------

function say(message) {
    const line = find('[data-a11y-message]');

    if (line) {
        line.textContent = message;
    }
}

function openMenu(open, { returnFocus = false } = {}) {
    const toggle = find('[data-a11y-toggle]');
    const panel = find('#painel-acessibilidade');

    if (!toggle || !panel) {
        return;
    }

    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));

    if (!open) {
        say('');
    }

    if (returnFocus) {
        toggle.focus();
    }
}

function isMenuOpen() {
    return find('#painel-acessibilidade')?.hidden === false;
}

/** Shows on the menu what is in use now. */
function refreshMenu() {
    const current = choices.read();
    const size = find('[data-a11y-size]');

    document.querySelectorAll('[data-a11y-switch]').forEach((button) => {
        button.setAttribute('aria-checked', String(current[button.dataset.a11ySwitch]));
    });

    if (size) {
        size.textContent = `${current.text}%`;
    }

    // aria-disabled keeps the button focusable, so the keyboard does not lose its place at the last size.
    document.querySelectorAll('button[data-a11y-text]').forEach((button) => {
        const edge = Number(button.dataset.a11yText) > 0 ? choices.sizes.at(-1) : choices.sizes[0];

        button.setAttribute('aria-disabled', String(current.text === edge));
    });
}

function changeText(step) {
    const position = choices.sizes.indexOf(choices.read().text) + step;

    if (choices.sizes[position]) {
        choices.set('text', choices.sizes[position]);
        refreshMenu();
    }
}

// --- Reading aloud ------------------------------------------------------------------------------------------------

const MAX_SPOKEN = 200;
const SKIPPED = 'script, style, noscript, textarea, select, [aria-hidden="true"], [data-a11y-menu], .a11y-listen';
let reading = null;

/** Portuguese voice of the device first: the other ones send the text to the servers of the browser maker. */
function portugueseVoice() {
    const voices = speech.getVoices().filter((voice) => voice.lang.toLowerCase().startsWith('pt'));
    const brazilian = voices.filter((voice) => /^pt[-_]br/i.test(voice.lang));

    return [...brazilian, ...voices].find((voice) => voice.localService) ?? brazilian[0] ?? voices[0] ?? null;
}

/** Long texts stop in the middle in some browsers, so each sentence goes alone and a huge one goes in pieces. */
function sentences(text) {
    const parts = text.replace(/\s+/g, ' ').trim().match(/[^.!?…]+[.!?…]*\s*/g) ?? [];

    return parts.flatMap((part) => part.match(new RegExp(`.{1,${MAX_SPOKEN}}(?:\\s|$)|.{1,${MAX_SPOKEN}}`, 'g')) ?? []).map((part) => part.trim()).filter(Boolean);
}

/** The visible text under an element, block by block, so the block being read can be highlighted. */
function blocksOf(root) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const blocks = [];

    while (walker.nextNode()) {
        const parent = walker.currentNode.parentElement;

        if (!walker.currentNode.data.trim() || parent.closest(SKIPPED) || parent.checkVisibility?.() === false) {
            continue;
        }

        let block = parent;
        while (block !== root && ['inline', 'contents'].includes(getComputedStyle(block).display)) {
            block = block.parentElement;
        }

        if (blocks.at(-1)?.element === block) {
            blocks.at(-1).text += ` ${walker.currentNode.data}`;
        } else {
            blocks.push({ element: block, text: walker.currentNode.data });
        }
    }

    return blocks;
}

function refreshReadButtons() {
    document.querySelectorAll('[data-a11y-read]').forEach((button) => {
        const active = reading?.target === button.dataset.a11yRead;
        const label = find('[data-a11y-read-text]', button) ?? button;

        label.textContent = active ? 'Parar de ouvir' : button.dataset.a11yReadLabel;
    });
}

function highlight(element) {
    find('.a11y-reading')?.classList.remove('a11y-reading');
    element?.classList.add('a11y-reading');
    element?.scrollIntoView({ block: 'nearest', behavior: prefersStillness() ? 'auto' : 'smooth' });
}

function stopReading() {
    if (!reading) {
        return;
    }

    reading = null;
    speech.cancel();
    highlight(null);
    refreshReadButtons();
}

function startReading(target, blocks) {
    const queue = blocks.flatMap(({ element, text }) => sentences(text).map((sentence) => ({ element, sentence })));
    const voice = portugueseVoice();

    stopReading();

    if (queue.length === 0) {
        say('Não há texto para ler aqui.');

        return;
    }

    if (!voice && speech.getVoices().length > 0) {
        say('Este aparelho não tem uma voz em português. Instale uma nas configurações do sistema para ouvir.');

        return;
    }

    const current = { target };
    const next = () => {
        if (reading !== current) {
            return;
        }

        const item = queue.shift();
        if (!item) {
            stopReading();

            return;
        }

        const utterance = new SpeechSynthesisUtterance(item.sentence);
        utterance.lang = voice?.lang ?? 'pt-BR';
        utterance.voice = voice;
        utterance.onend = next;
        utterance.onerror = () => reading === current && stopReading();
        // Chrome drops the events of an utterance nobody holds.
        current.utterance = utterance;

        highlight(item.element);
        speech.speak(utterance);
    };

    reading = current;
    say('');
    refreshReadButtons();
    next();
}

function toggleReading(target) {
    if (reading?.target === target) {
        stopReading();

        return;
    }

    const selected = target === 'conteudo' ? window.getSelection()?.toString().trim() : '';
    const parts = target.split(' ').map((id) => document.getElementById(id)).filter(Boolean);

    startReading(target, selected ? [{ element: null, text: selected }] : parts.flatMap(blocksOf));
}

// --- VLibras ------------------------------------------------------------------------------------------------------

function openLibras() {
    const button = window.VLibrasWidget?.initBtn;

    if (button) {
        openMenu(false, { returnFocus: true });
        button.click();
    } else {
        say('O VLibras não respondeu. Confira a internet e tente de novo.');
    }
}

// Once opened, VLibras listens to the clicks of the body it found, and Livewire would throw that body away. While it is
// in use the pages load whole: VLibras remembers that it was open and comes back by itself.
document.addEventListener('livewire:navigate', (event) => {
    if (!document.getElementById('vlibras-app-root')) {
        return;
    }

    event.preventDefault();

    if (event.detail.history) {
        window.location.reload();
    } else {
        window.location.assign(event.detail.url);
    }
});

// --- Page changes -------------------------------------------------------------------------------------------------

// Livewire rewrites the attributes of <html> and replaces the body: the choices and the closed VLibras button go back.
document.addEventListener('livewire:navigating', (event) => {
    const librasButton = document.getElementById('vlibras-access-wrapper');

    stopReading();

    event.detail.onSwap(() => {
        choices.apply();

        // A page that comes from the history may bring an empty copy of the button.
        document.getElementById('vlibras-access-wrapper')?.remove();
        if (librasButton) {
            document.body.append(librasButton);
        }
    });
});

let visited = window.location.href;

document.addEventListener('livewire:navigated', () => {
    refreshMenu();
    openMenu(false);

    // A whole page load makes screen readers say the title. Here nothing would tell that the page changed.
    if (visited !== window.location.href) {
        visited = window.location.href;

        const announcement = document.createElement('p');
        announcement.className = 'sr-only';
        announcement.setAttribute('role', 'status');
        document.body.append(announcement);
        window.setTimeout(() => {
            announcement.textContent = document.title;
        }, 150);
    }
});

// --- Forms --------------------------------------------------------------------------------------------------------

/** Takes the person to the first field that needs attention, instead of leaving them on the send button. */
function focusFirstError(root) {
    const field = [...root.querySelectorAll('[aria-invalid="true"]')].find((element) => element.getClientRects().length > 0);

    field?.focus();
}

document.addEventListener('livewire:init', () => {
    let sent = null;

    document.addEventListener('submit', (event) => {
        sent = event.target;
    }, true);

    // "Publicar" is a button beside the submit one. Other buttons of a form (add, remove) must not move the focus to an
    // error that was already there.
    document.addEventListener('click', (event) => {
        const form = event.target.closest?.('[wire\\:click]')?.closest('form');

        if (form && !form.querySelector('[aria-invalid="true"]')) {
            sent = form;
        }
    }, true);

    window.Livewire.interceptMessage(({ message, onSuccess }) => {
        const form = sent;

        if (!form || !message.component.el.contains(form)) {
            return;
        }

        sent = null;
        onSuccess(({ onRender }) => onRender(() => form.isConnected && focusFirstError(form)));
    });
});

// --- Events -------------------------------------------------------------------------------------------------------

document.addEventListener('click', (event) => {
    const on = (selector) => event.target.closest?.(selector);
    const reader = on('[data-a11y-read]');

    if (reader) {
        toggleReading(reader.dataset.a11yRead);
    } else if (on('[data-a11y-toggle]')) {
        openMenu(!isMenuOpen());
    } else if (on('[data-a11y-close]')) {
        openMenu(false, { returnFocus: true });
    } else if (on('button[data-a11y-text]')) {
        changeText(Number(on('button[data-a11y-text]').dataset.a11yText));
    } else if (on('[data-a11y-switch]')) {
        const name = on('[data-a11y-switch]').dataset.a11ySwitch;

        choices.set(name, !choices.read()[name]);
        refreshMenu();
    } else if (on('[data-a11y-libras]')) {
        openLibras();
    } else if (on('[data-a11y-reset]')) {
        stopReading();
        choices.reset();
        refreshMenu();
        say('Tudo voltou ao padrão.');
    } else if (isMenuOpen() && !on('[data-a11y-menu], #vlibras-access-wrapper, #vlibras-app-root')) {
        openMenu(false);
    }
});

// A click on the menu must not undo the selection the person wants to hear.
document.addEventListener('mousedown', (event) => {
    if (event.target.closest?.('[data-a11y-menu] button')) {
        event.preventDefault();
        event.target.closest('button').focus({ preventScroll: true });
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && isMenuOpen()) {
        openMenu(false, { returnFocus: true });
    }
});

window.addEventListener('pagehide', () => speech?.cancel());

// Access pages come back from the server with the errors in place, without Livewire.
function start() {
    refreshMenu();
    focusFirstError(document);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
