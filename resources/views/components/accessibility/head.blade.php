{{--
    Accessibility choices of this browser, applied before the first paint so the page never flashes in the wrong size
    or colour. They stay in the browser on purpose: needing high contrast or a screen reading says something about the
    person's health, so the server never receives it.

    VLibras is the Libras translator of the federal government. It runs on their servers, so it loads without blocking
    the page, and the site works the same when it is out of reach.
--}}
<script>
    window.zeraFaseAccessibility = (() => {
        const key = 'zerafase:acessibilidade';
        const sizes = [100, 110, 125, 150, 175, 200];
        const switches = ['contrast', 'font', 'spacing', 'links', 'still'];
        const root = document.documentElement;
        const prefers = (feature) => window.matchMedia(`(${feature})`).matches;
        let saved = {};

        try {
            saved = JSON.parse(window.localStorage.getItem(key)) ?? {};
        } catch {
            // Private browsing or a broken value: the page starts with what the system asks for.
        }

        const read = () => ({
            text: sizes.includes(saved.text) ? saved.text : 100,
            contrast: saved.contrast ?? prefers('prefers-contrast: more'),
            font: saved.font ?? false,
            spacing: saved.spacing ?? false,
            links: saved.links ?? false,
            still: saved.still ?? prefers('prefers-reduced-motion: reduce'),
        });

        const apply = () => {
            const choices = read();

            switches.forEach((name) => root.toggleAttribute(`data-a11y-${name}`, choices[name] === true));
            root.toggleAttribute('data-a11y-speech', 'speechSynthesis' in window);
            root.style.fontSize = choices.text === 100 ? '' : `${choices.text}%`;
            measure();
        };

        // Media queries ignore the text size chosen here. With letters twice as big, a wide screen holds what a small
        // one would, so the layout must fold the same way it does on a phone.
        const measure = () => {
            const { text } = read();
            const room = window.innerWidth / (text / 100);

            root.toggleAttribute('data-a11y-narrow', text > 100 && room < 1024);
            root.toggleAttribute('data-a11y-tight', text > 100 && room < 640);
        };

        const keep = (next) => {
            saved = next;

            try {
                window.localStorage.setItem(key, JSON.stringify(saved));
            } catch {
                // The choice still holds while the page is open.
            }

            apply();
        };

        apply();
        window.addEventListener('resize', measure);

        return { sizes, read, apply, set: (name, value) => keep({ ...saved, [name]: value }), reset: () => keep({}) };
    })();
</script>
<script src="https://vlibras.gov.br/app/vlibras-plugin.js" async></script>
