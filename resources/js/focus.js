// The button somebody presses is often gone afterwards: the list gives way to one student, the form closes. The action
// then says where on the page the person goes on from: $this->dispatch('focus-on', id: 'relatorio-final').

window.addEventListener('focus-on', ({ detail: { id, scroll = false } }) => {
    // The page already changed. Alpine finishes setting up the new parts before the next frame.
    window.requestAnimationFrame(() => {
        const target = document.getElementById(id);

        target?.focus({ preventScroll: true });

        // A form that closes moves what is below it, so what was just saved may be off the screen.
        target?.scrollIntoView({ block: scroll ? 'center' : 'nearest' });
    });
});
