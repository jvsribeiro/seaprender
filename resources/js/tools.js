// Alpine components of the lesson tools.
const SOUND_KEY = 'se-aprender:ferramentas:som';
const LAST_TOOL_KEY = 'se-aprender:ferramentas:ultima';
const TURN = Math.PI * 2;
const MAX_LABELLED_SLICES = 24;
const MAX_FREE_ITEMS = 24;
const MAX_FREE_ITEM_LENGTH = 40;
const MAX_TEAMS = 6;
const MIN_TEAMS = 2;
const MAX_SCORE = 9999;
const DRAW_TIMEOUT_MS = 15000;

// Fill and text colors of the wheel slices, all with at least 4.5:1 contrast.
const WHEEL_COLORS = [
    ['#004c94', '#ffffff'],
    ['#f7941d', '#071a33'],
    ['#116246', '#ffffff'],
    ['#fbc483', '#071a33'],
    ['#a81c3d', '#ffffff'],
    ['#422275', '#ffffff'],
];

// Cells of a 3 × 3 grid that hold a pip for each face of a six-sided die.
const PIPS = {
    1: [4],
    2: [0, 8],
    3: [0, 4, 8],
    4: [0, 2, 6, 8],
    5: [0, 2, 4, 6, 8],
    6: [0, 2, 3, 5, 6, 8],
};

// Private browsing may refuse localStorage; the tools then simply forget their settings.
const remember = {
    get(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    },

    set(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            // Nothing to keep.
        }
    },
};

function reducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

/**
 * Uniform integer in [0, max) from the browser's cryptographic source.
 * Values above the largest multiple of max are drawn again, so no result is favored.
 */
function randomInt(max) {
    const limit = Math.floor(0x100000000 / max) * max;
    const buffer = new Uint32Array(1);

    do {
        window.crypto.getRandomValues(buffer);
    } while (buffer[0] >= limit);

    return buffer[0] % max;
}

// Sounds are synthesized, so the tools ship no audio files. They stay off until the teacher turns them on.
const sound = {
    context: null,
    on: remember.get(SOUND_KEY) === '1',

    play(frequency, duration, { volume = 0.06, delay = 0 } = {}) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;

        if (!this.on || !AudioContext) {
            return;
        }

        try {
            this.context ??= new AudioContext();
            if (this.context.state === 'suspended') {
                this.context.resume();
            }

            const start = this.context.currentTime + delay;
            const oscillator = this.context.createOscillator();
            const gain = this.context.createGain();

            oscillator.type = 'square';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(volume, start);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
            oscillator.connect(gain).connect(this.context.destination);
            oscillator.start(start);
            oscillator.stop(start + duration);
        } catch {
            // The tools work the same without sound.
        }
    },

    tick() {
        this.play(880, 0.03, { volume: 0.03 });
    },

    ding() {
        this.play(659, 0.12);
        this.play(988, 0.3, { delay: 0.12 });
    },

    alarm() {
        [0, 0.35, 0.7].forEach((delay) => this.play(1046, 0.25, { delay, volume: 0.08 }));
    },
};

function sliceColors(index, count) {
    // The last slice touches the first one, so it never repeats the first color.
    const closesTheCircle = count > 1 && index === count - 1 && index % WHEEL_COLORS.length === 0;

    return WHEEL_COLORS[closesTheCircle ? 2 : index % WHEEL_COLORS.length];
}

function fitText(context, text, maxWidth) {
    if (context.measureText(text).width <= maxWidth) {
        return text;
    }

    let fitted = text;
    while (fitted.length > 1 && context.measureText(fitted + '…').width > maxWidth) {
        fitted = fitted.slice(0, -1);
    }

    return fitted + '…';
}

/**
 * Paint a wheel whose pointer sits at the top. Slice 0 starts at the pointer when rotation is zero.
 * Past MAX_LABELLED_SLICES the names would be unreadable, so only the colors are drawn.
 */
function drawWheel(canvas, labels, rotation, winner = -1) {
    const size = canvas?.clientWidth ?? 0;

    if (!size) {
        return;
    }

    const ratio = window.devicePixelRatio || 1;
    const pixels = Math.round(size * ratio);
    if (canvas.width !== pixels) {
        canvas.width = pixels;
        canvas.height = pixels;
    }

    const context = canvas.getContext('2d');
    const center = size / 2;
    const radius = center - 6;
    const count = labels.length;
    const slice = TURN / Math.max(1, count);
    const startOf = (index) => rotation + index * slice - Math.PI / 2;
    const tracePath = (index) => {
        context.beginPath();
        context.moveTo(center, center);
        context.arc(center, center, radius, startOf(index), startOf(index) + slice);
        context.closePath();
    };

    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    context.clearRect(0, 0, size, size);
    context.strokeStyle = '#071a33';

    if (count === 0) {
        context.beginPath();
        context.arc(center, center, radius, 0, TURN);
        context.fillStyle = '#e3e7ee';
        context.fill();
    }

    const fontSize = Math.max(10, Math.round(((count <= 8 ? 17 : count <= 14 ? 14 : 12) * size) / 360));
    context.font = `600 ${fontSize}px "Figtree Variable", ui-sans-serif, system-ui, sans-serif`;
    context.textAlign = 'right';
    context.textBaseline = 'middle';

    labels.forEach((label, index) => {
        const [fill, ink] = sliceColors(index, count);

        tracePath(index);
        context.fillStyle = fill;
        context.fill();
        context.lineWidth = count > 60 ? 0.5 : 2;
        context.stroke();

        if (count <= MAX_LABELLED_SLICES) {
            context.save();
            context.translate(center, center);
            context.rotate(startOf(index) + slice / 2);
            context.fillStyle = ink;
            context.fillText(fitText(context, String(label), radius * 0.68), radius - 12, 0);
            context.restore();
        }
    });

    if (winner >= 0 && winner < count) {
        tracePath(winner);
        context.lineWidth = 6;
        context.strokeStyle = '#ffffff';
        context.stroke();
        context.strokeStyle = '#071a33';
    }

    context.beginPath();
    context.arc(center, center, radius, 0, TURN);
    context.lineWidth = 5;
    context.stroke();

    context.beginPath();
    context.arc(center, center, radius * 0.14, 0, TURN);
    context.fillStyle = '#fff8ee';
    context.fill();
    context.lineWidth = 4;
    context.stroke();
}

/**
 * Turn the wheel of a component until the given slice rests under the pointer.
 * The component provides labels(), paint(), rotation and frame.
 */
function spinWheel(component, index) {
    const count = component.labels().length;
    const slice = TURN / count;
    const jitter = (randomInt(1000) / 1000 - 0.5) * slice * 0.7;
    const from = ((component.rotation % TURN) + TURN) % TURN;
    const target = (((-(index + 0.5) * slice + jitter) % TURN) + TURN) % TURN;
    const distance = ((target - from + TURN) % TURN) + TURN * 5;

    if (reducedMotion()) {
        component.rotation = from + distance;
        component.paint();

        return Promise.resolve();
    }

    return new Promise((resolve) => {
        const duration = 4500;
        const started = performance.now();
        let lastSlice = 0;
        let lastTick = 0;

        const step = (now) => {
            const progress = Math.min(1, (now - started) / duration);
            component.rotation = from + distance * (1 - (1 - progress) ** 4);
            component.paint();

            const passed = Math.floor((component.rotation - from) / slice);
            if (passed !== lastSlice && now - lastTick > 45) {
                lastSlice = passed;
                lastTick = now;
                sound.tick();
            }

            if (progress < 1) {
                component.frame = window.requestAnimationFrame(step);
            } else {
                resolve();
            }
        };

        component.frame = window.requestAnimationFrame(step);
    });
}

// Shared by the tools that can fill the projector. Spread it into the component: it holds no getters.
function stage() {
    return {
        fullscreen: false,
        fullscreenError: false,

        syncFullscreen() {
            this.fullscreen = document.fullscreenElement === this.$root;
        },

        async toggleFullscreen() {
            this.fullscreenError = false;

            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else {
                    await this.$root.requestFullscreen();
                }
            } catch {
                this.fullscreenError = true;
            }
        },
    };
}

function parseItems(text) {
    return text
        .split(/\r?\n/)
        .map((item) => item.trim().slice(0, MAX_FREE_ITEM_LENGTH))
        .filter((item) => item !== '');
}

function defaultTeams() {
    return [
        { name: 'Equipe 1', score: 0 },
        { name: 'Equipe 2', score: 0 },
    ];
}

function loadTeams(key) {
    try {
        const saved = JSON.parse(remember.get(key) ?? 'null');

        if (!Array.isArray(saved) || saved.length < MIN_TEAMS) {
            return defaultTeams();
        }

        return saved.slice(0, MAX_TEAMS).map((team, index) => ({
            name: String(team?.name ?? `Equipe ${index + 1}`).slice(0, 24),
            score: clamp(Number.parseInt(team?.score, 10) || 0, 0, MAX_SCORE),
        }));
    } catch {
        return defaultTeams();
    }
}

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.store('lessonSound', {
        on: sound.on,

        toggle() {
            this.on = !this.on;
            sound.on = this.on;
            remember.set(SOUND_KEY, this.on ? '1' : '0');
            sound.ding();
        },
    });

    // The launcher: one panel open at a time, chosen in the browser and reachable by hash.
    Alpine.data('lessonTools', () => ({
        tool: '',
        tools: [],
        aliases: { sorteio: 'roleta' },
        onHashChange: null,

        init() {
            this.tools = [...this.$root.querySelectorAll('[data-tool-panel]')].map((panel) => panel.dataset.toolPanel);
            // A link to a tool wins, then the room that is already open, then the tool used last.
            this.tool = this.fromHash()
                ?? this.known(this.$root.dataset.startTool)
                ?? this.known(remember.get(LAST_TOOL_KEY))
                ?? this.tools[0]
                ?? '';

            if (this.fromHash()) {
                this.reveal(this.tool);
            }

            this.onHashChange = () => {
                this.tool = this.fromHash() ?? this.tool;
            };
            window.addEventListener('hashchange', this.onHashChange);
        },

        destroy() {
            window.removeEventListener('hashchange', this.onHashChange);
        },

        known(tool) {
            return this.tools.includes(tool) ? tool : null;
        },

        fromHash() {
            let hash = window.location.hash.slice(1);

            try {
                hash = decodeURIComponent(hash);
            } catch {
                return null;
            }

            return this.known(this.aliases[hash] ?? hash);
        },

        open(tool) {
            if (!this.known(tool)) {
                return;
            }

            this.tool = tool;
            remember.set(LAST_TOOL_KEY, tool);
            // history.state belongs to Livewire's navigation and must survive the hash change.
            window.history.replaceState(window.history.state, '', '#' + tool);
            this.reveal(tool);
        },

        // The panels have no element with the id of the hash, so the browser does not scroll by itself.
        reveal(tool) {
            this.$nextTick(() => {
                this.$root.querySelector(`[data-tool-panel="${tool}"]`)?.scrollIntoView({
                    block: 'nearest',
                    behavior: reducedMotion() ? 'auto' : 'smooth',
                });
            });
        },
    }));

    // The server draws the student. The wheel only animates toward the slice of that choice.
    Alpine.data('studentWheel', () => ({
        ...stage(),
        entries: [],
        rotation: 0,
        spinning: false,
        winner: -1,
        frame: null,
        observer: null,
        resizer: null,

        init() {
            const root = this.$root;

            this.entries = this.readEntries();
            this.observer = new MutationObserver(() => {
                // A landed slice stays under the pointer until the next spin or a new cycle.
                if (!this.spinning && (this.winner < 0 || !root.dataset.drawKey)) {
                    this.refresh();
                }
            });
            this.observer.observe(root, { attributeFilter: ['data-entries', 'data-draw-key'] });
            // The canvas ref exists only after Alpine walks the children. Painting on resize also covers
            // the moment the panel opens, when the canvas goes from no size to its real one.
            this.$nextTick(() => {
                this.resizer = new ResizeObserver(() => this.paint());
                this.resizer.observe(this.$refs.canvas);
            });
        },

        destroy() {
            this.observer?.disconnect();
            this.resizer?.disconnect();
            window.cancelAnimationFrame(this.frame);
        },

        readEntries() {
            try {
                const entries = JSON.parse(this.$root.dataset.entries || '[]');

                return Array.isArray(entries) ? entries : [];
            } catch {
                return [];
            }
        },

        labels() {
            return this.entries.map((entry) => entry.label);
        },

        refresh() {
            this.entries = this.readEntries();
            this.winner = -1;
            this.paint();
        },

        paint() {
            drawWheel(this.$refs.canvas, this.labels(), this.rotation, this.winner);
        },

        async spin() {
            if (this.spinning) {
                return;
            }

            this.refresh();
            this.spinning = true;

            let drawnId = null;
            try {
                // A request that never answers must not leave the wheel locked.
                drawnId = await Promise.race([
                    this.$wire.drawStudent(),
                    new Promise((resolve) => window.setTimeout(resolve, DRAW_TIMEOUT_MS, null)),
                ]);
            } catch {
                // The component shows the server's message.
            }

            const index = this.entries.findIndex((entry) => entry.id === drawnId);
            if (index >= 0) {
                await spinWheel(this, index);
                this.winner = index;
                this.paint();
                sound.ding();
            } else {
                this.refresh();
            }

            this.spinning = false;
        },
    }));

    // Everything here stays in the browser: items, draw and result.
    Alpine.data('freeWheel', (classroomId) => ({
        ...stage(),
        text: '',
        items: [],
        ignored: 0,
        rotation: 0,
        spinning: false,
        winner: -1,
        result: '',
        frame: null,
        resizer: null,

        init() {
            this.text = remember.get(this.storageKey()) ?? '';
            this.apply();
            this.$watch('text', () => {
                if (!this.spinning) {
                    this.apply();
                }
            });
            this.$nextTick(() => {
                this.resizer = new ResizeObserver(() => this.paint());
                this.resizer.observe(this.$refs.canvas);
            });
        },

        destroy() {
            this.resizer?.disconnect();
            window.cancelAnimationFrame(this.frame);
        },

        storageKey() {
            return `se-aprender:roleta-livre:${classroomId}`;
        },

        apply() {
            const items = parseItems(this.text);

            this.items = items.slice(0, MAX_FREE_ITEMS);
            this.ignored = items.length - this.items.length;
            this.winner = -1;
            this.result = '';
            remember.set(this.storageKey(), this.text);
            this.paint();
        },

        labels() {
            return this.items;
        },

        paint() {
            drawWheel(this.$refs.canvas, this.items, this.rotation, this.winner);
        },

        useExample() {
            this.text = ['Explicar com as suas palavras', 'Dar um exemplo', 'Resolver no quadro', 'Fazer uma pergunta', 'Escolher o próximo'].join('\n');
        },

        async spin() {
            if (this.spinning || this.items.length < 2) {
                return;
            }

            this.spinning = true;
            this.winner = -1;
            this.result = '';

            const index = randomInt(this.items.length);
            await spinWheel(this, index);

            this.winner = index;
            this.result = this.items[index];
            this.paint();
            sound.ding();
            this.spinning = false;
        },

        removeResult() {
            const lines = this.text.split(/\r?\n/);
            const position = lines.findIndex((line) => line.trim().slice(0, MAX_FREE_ITEM_LENGTH) === this.result);

            if (position >= 0) {
                lines.splice(position, 1);
                this.text = lines.join('\n');
            }
        },
    }));

    Alpine.data('lessonTimer', () => ({
        ...stage(),
        total: 300,
        remainingMs: 300000,
        running: false,
        finished: false,
        deadline: 0,
        ticker: null,
        lastSecond: null,
        minutes: '5',
        seconds: '0',

        destroy() {
            window.clearInterval(this.ticker);
        },

        choose(seconds) {
            this.stop();
            this.total = seconds;
            this.remainingMs = seconds * 1000;
            this.finished = false;
            this.minutes = String(Math.floor(seconds / 60));
            this.seconds = String(seconds % 60);
        },

        applyCustom() {
            const minutes = clamp(Number.parseInt(this.minutes, 10) || 0, 0, 180);
            const seconds = clamp(Number.parseInt(this.seconds, 10) || 0, 0, 59);

            if (minutes * 60 + seconds > 0) {
                this.choose(minutes * 60 + seconds);
            }
        },

        start() {
            if (this.running) {
                return;
            }

            if (this.remainingMs <= 0) {
                this.remainingMs = this.total * 1000;
            }

            this.finished = false;
            // A deadline keeps the count right even when the browser slows timers of a hidden tab.
            this.deadline = performance.now() + this.remainingMs;
            this.running = true;
            this.ticker = window.setInterval(() => this.tick(), 200);
        },

        pause() {
            if (this.running) {
                this.remainingMs = Math.max(0, this.deadline - performance.now());
                this.stop();
            }
        },

        reset() {
            this.stop();
            this.remainingMs = this.total * 1000;
            this.finished = false;
        },

        stop() {
            this.running = false;
            window.clearInterval(this.ticker);
            this.ticker = null;
        },

        tick() {
            this.remainingMs = Math.max(0, this.deadline - performance.now());

            const second = this.secondsLeft();
            if (second !== this.lastSecond) {
                this.lastSecond = second;
                if (second > 0 && second <= 10) {
                    sound.tick();
                }
            }

            if (this.remainingMs === 0) {
                this.stop();
                this.finished = true;
                sound.alarm();
            }
        },

        secondsLeft() {
            return Math.ceil(this.remainingMs / 1000);
        },

        display() {
            const seconds = this.secondsLeft();

            return String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
        },

        low() {
            const seconds = this.secondsLeft();

            return seconds > 0 && seconds <= 10 && this.remainingMs < this.total * 1000;
        },
    }));

    Alpine.data('lessonDice', () => ({
        ...stage(),
        sides: 6,
        value: null,
        rolling: false,
        history: [],
        roller: null,

        destroy() {
            window.clearInterval(this.roller);
        },

        choose(sides) {
            if (!this.rolling) {
                this.sides = sides;
                this.value = null;
            }
        },

        roll() {
            if (this.rolling) {
                return;
            }

            const result = randomInt(this.sides) + 1;
            const settle = () => {
                this.value = result;
                this.rolling = false;
                this.history = [{ sides: this.sides, value: result }, ...this.history].slice(0, 6);
                sound.ding();
            };

            if (reducedMotion()) {
                settle();

                return;
            }

            let turns = 0;
            this.rolling = true;
            this.roller = window.setInterval(() => {
                this.value = randomInt(this.sides) + 1;
                sound.tick();

                if (++turns >= 10) {
                    window.clearInterval(this.roller);
                    settle();
                }
            }, 80);
        },

        hasPip(cell) {
            return (PIPS[this.value] ?? []).includes(cell);
        },
    }));

    // Scores live only in this browser, one board per classroom.
    Alpine.data('teamScoreboard', (classroomId) => ({
        ...stage(),
        teams: [],
        confirmingReset: false,
        maxTeams: MAX_TEAMS,
        minTeams: MIN_TEAMS,

        init() {
            const key = `se-aprender:placar:${classroomId}`;

            this.teams = loadTeams(key);
            this.$watch('teams', (teams) => remember.set(key, JSON.stringify(teams)));
        },

        add() {
            if (this.teams.length < MAX_TEAMS) {
                this.teams.push({ name: `Equipe ${this.teams.length + 1}`, score: 0 });
            }
        },

        remove(index) {
            if (this.teams.length > MIN_TEAMS) {
                this.teams.splice(index, 1);
            }
        },

        change(index, amount) {
            const team = this.teams[index];

            team.score = clamp(team.score + amount, 0, MAX_SCORE);
            if (amount > 0) {
                sound.tick();
            }
        },

        reset() {
            this.teams.forEach((team) => {
                team.score = 0;
            });
            this.confirmingReset = false;
        },

        leads(team) {
            return team.score > 0 && team.score === Math.max(...this.teams.map((other) => other.score));
        },
    }));
});
