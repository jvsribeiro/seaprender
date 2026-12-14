/**
 * Chiptune effects of the game, synthesized in the browser so no audio file has to be downloaded.
 * Each note is [frequency in Hz, start in seconds, duration in seconds, wave, volume].
 */
const EFFECTS = {
    count: [[523.25, 0, 0.12]],
    go: [[783.99, 0, 0.1], [1046.5, 0.1, 0.3]],
    tick: [[1318.51, 0, 0.05, 'square', 0.05]],
    join: [[880, 0, 0.06, 'square', 0.05], [1174.66, 0.06, 0.1, 'square', 0.05]],
    lock: [[659.25, 0, 0.07, 'triangle', 0.14], [987.77, 0.07, 0.14, 'triangle', 0.14]],
    reveal: [[392, 0, 0.1, 'triangle', 0.14], [523.25, 0.1, 0.1, 'triangle', 0.14], [659.25, 0.2, 0.24, 'triangle', 0.14]],
    correct: [[523.25, 0, 0.09], [659.25, 0.09, 0.09], [783.99, 0.18, 0.09], [1046.5, 0.27, 0.32]],
    wrong: [[311.13, 0, 0.16, 'sawtooth', 0.07], [233.08, 0.16, 0.16, 'sawtooth', 0.07], [174.61, 0.32, 0.4, 'sawtooth', 0.07]],
    timeout: [[220, 0, 0.2, 'sawtooth', 0.07], [164.81, 0.22, 0.45, 'sawtooth', 0.07]],
    leaderboard: [[392, 0, 0.08], [493.88, 0.08, 0.08], [587.33, 0.16, 0.08], [783.99, 0.24, 0.28]],
    drum: [[110, 0, 0.09, 'triangle', 0.2], [110, 0.14, 0.09, 'triangle', 0.2], [146.83, 0.28, 0.22, 'triangle', 0.2]],
    finish: [[523.25, 0, 0.12], [392, 0.12, 0.12], [523.25, 0.24, 0.3]],
    fanfare: [
        [523.25, 0, 0.12], [523.25, 0.14, 0.12], [523.25, 0.28, 0.12], [659.25, 0.42, 0.24],
        [587.33, 0.68, 0.12], [659.25, 0.82, 0.12], [783.99, 0.96, 0.5],
        [261.63, 0, 0.4, 'triangle', 0.12], [329.63, 0.42, 0.24, 'triangle', 0.12], [392, 0.96, 0.5, 'triangle', 0.12],
    ],
};

const LAST_SECONDS = 5;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('sePergunta', () => ({
        fullscreen: false,
        fullscreenError: false,
        soundOn: false,
        audioError: false,
        mutedByChoice: false,
        remainingMs: 0,
        boardRound: null,
        clockKey: '',
        stageKey: null,
        deadline: 0,
        lastSecond: null,
        playerCount: 0,
        refreshedAtDeadline: false,
        observer: null,
        ticker: null,
        soundtrack: null,
        audioContext: null,

        init() {
            this.$nextTick(() => {
                this.soundtrack = this.$refs.soundtrack;
                if (this.soundtrack) {
                    this.soundtrack.volume = 0.35;
                }
            });

            this.playerCount = Number(this.$root.dataset.gamePlayers);
            this.observer = new MutationObserver(() => this.sync());
            this.observer.observe(this.$root, {
                attributeFilter: [
                    'data-game-phase', 'data-game-round', 'data-game-deadline', 'data-game-clock',
                    'data-game-active', 'data-game-players', 'data-game-outcome',
                ],
            });
            this.sync();
        },

        destroy() {
            this.observer?.disconnect();
            window.clearInterval(this.ticker);
            this.soundtrack?.pause();
            this.audioContext?.close().catch(() => {});
        },

        sync() {
            this.syncStage();
            this.syncClock();
        },

        /** Plays the effect of a new phase. The first render only records where the game is. */
        syncStage() {
            const { gamePhase, gameRound, gameHost, gamePlayers, gameOutcome, gamePodium } = this.$root.dataset;
            const stage = gamePhase + ':' + gameRound;
            const previousPhase = this.stageKey?.split(':')[0];
            const players = Number(gamePlayers);

            if (gamePhase === 'lobby' && players > this.playerCount && this.stageKey !== null) {
                this.playEffect('join');
            }
            this.playerCount = players;

            if (stage === this.stageKey) {
                return;
            }

            const firstRender = this.stageKey === null;
            this.stageKey = stage;
            if (firstRender) {
                return;
            }

            if (gamePhase === 'question' && previousPhase === 'countdown') {
                this.playEffect('go');
            } else if (gamePhase === 'reveal') {
                this.playEffect(gameHost === '1' ? 'reveal' : ({ correct: 'correct', wrong: 'wrong', timeout: 'timeout' }[gameOutcome] ?? 'reveal'));
            } else if (gamePhase === 'finished') {
                this.playPodium(gameHost === '1', gameOutcome, gamePodium);
            }
        },

        /** The host hears a drum for each place and the fanfare for the winner, in step with the podium animation. */
        playPodium(host, outcome, podium) {
            const reveals = host ? (podium ?? '').split(',').filter(Boolean).map((delay) => Number(delay) / 1000) : [];

            if (reveals.length === 0) {
                this.playEffect(host || outcome === 'podium' ? 'fanfare' : 'finish');
                return;
            }

            const winner = Math.max(...reveals);
            reveals.forEach((delay) => this.playEffect(delay === winner ? 'fanfare' : 'drum', delay));
        },

        syncClock() {
            const { gamePhase, gameDeadline, gameClock, gameActive } = this.$root.dataset;
            const timed = Number(gameDeadline) > 0 && gameActive === '1';

            if (gamePhase === 'finished' || gameActive !== '1') {
                this.soundtrack?.pause();
            }

            if (!timed) {
                window.clearInterval(this.ticker);
                this.ticker = null;
                this.clockKey = '';
                this.remainingMs = 0;
                return;
            }

            const key = gamePhase + ':' + gameDeadline;
            const estimate = performance.now() + Math.max(0, Number(gameDeadline) - Number(gameClock));
            if (key === this.clockKey) {
                this.deadline = Math.min(this.deadline, estimate);
            } else {
                this.clockKey = key;
                this.deadline = estimate;
                this.lastSecond = null;
                this.refreshedAtDeadline = false;
            }

            this.tick();
            this.ticker ??= window.setInterval(() => this.tick(), 100);
        },

        tick() {
            this.remainingMs = Math.max(0, this.deadline - performance.now());
            this.playSecond();

            if (this.remainingMs === 0 && !this.refreshedAtDeadline) {
                this.refreshedAtDeadline = true;
                this.$wire.$refresh().catch(() => {});
            }
        },

        /** One beep for each second of the countdown and a tick for each of the last seconds of a question. */
        playSecond() {
            const second = this.secondsLeft;
            if (second === this.lastSecond) {
                return;
            }

            this.lastSecond = second;
            if (second < 1) {
                return;
            }

            const phase = this.$root.dataset.gamePhase;
            if (phase === 'countdown') {
                this.playEffect('count');
            } else if (phase === 'question' && second <= LAST_SECONDS) {
                this.playEffect('tick');
            }
        },

        get secondsLeft() {
            return Math.ceil(this.remainingMs / 1000);
        },

        get musicAllowed() {
            return this.$root.dataset.gamePhase !== 'finished' && this.$root.dataset.gameActive === '1';
        },

        /** Called by the host when the game starts: that click is the gesture browsers ask for before any sound. */
        startMusic() {
            if (this.mutedByChoice) {
                return;
            }

            this.soundOn = true;
            this.unlockEffects();
            if (this.soundtrack?.paused) {
                this.playMusic();
            }
        },

        toggleMusic() {
            this.audioError = false;
            this.soundOn = !this.soundOn;
            this.mutedByChoice = !this.soundOn;

            if (!this.soundOn) {
                this.soundtrack?.pause();
                return;
            }

            this.unlockEffects();
            this.playMusic();
        },

        playMusic() {
            this.audioError = false;

            if (!this.soundtrack || !this.musicAllowed) {
                return;
            }

            this.soundtrack.play().catch((error) => {
                this.audioError = error.name !== 'AbortError';
            });
        },

        /** Creates the synthesizer inside a click handler, so nothing ever plays before the person asks for sound. */
        unlockEffects() {
            const AudioContext = window.AudioContext ?? window.webkitAudioContext;
            if (!AudioContext) {
                return;
            }

            try {
                this.audioContext ??= new AudioContext();
                this.audioContext.resume().catch(() => {});
            } catch {
                this.audioContext = null;
            }
        },

        playEffect(name, delay = 0) {
            const context = this.audioContext;
            if (!this.soundOn || context?.state !== 'running' || !EFFECTS[name]) {
                return;
            }

            const begin = context.currentTime + delay + 0.02;
            for (const [frequency, offset, duration, wave = 'square', volume = 0.08] of EFFECTS[name]) {
                const oscillator = context.createOscillator();
                const gain = context.createGain();
                const start = begin + offset;

                oscillator.type = wave;
                oscillator.frequency.setValueAtTime(frequency, start);
                gain.gain.setValueAtTime(0.0001, start);
                gain.gain.exponentialRampToValueAtTime(volume, start + 0.01);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
                oscillator.connect(gain).connect(context.destination);
                oscillator.start(start);
                oscillator.stop(start + duration + 0.03);
            }
        },

        /** Second step of the host's reveal: the ranking between two questions. */
        openBoard(round) {
            this.boardRound = round;
            this.playEffect('leaderboard');
            this.$nextTick(() => this.$refs.nextRound?.focus());
        },

        closeBoard() {
            this.boardRound = null;
            this.$nextTick(() => this.$refs.openBoard?.focus());
        },

        async toggleFullscreen() {
            this.fullscreenError = false;

            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else {
                    await this.$refs.stage.requestFullscreen();
                }
            } catch {
                this.fullscreenError = true;
            }
        },
    }));
});
