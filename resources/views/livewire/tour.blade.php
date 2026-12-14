<div>
    @if ($steps !== [])
        <div
            x-data="guidedTour(@js(['steps' => $steps, 'autostart' => $autostart]))"
            x-on:tour-start.window="start()"
            x-on:keydown.escape.window="open && finish()"
            x-on:keydown.right.window="open && next()"
            x-on:keydown.left.window="open && back()"
            x-on:resize.window="open && place()"
            x-on:scroll.window.passive="open && place()"
            wire:ignore
        >
            <template x-if="open">
                <div class="tour-layer">
                    <div class="tour-blocker" x-bind:class="spot || 'tour-blocker-dim'"></div>
                    <div class="tour-spot" x-show="spot" x-bind:style="spotStyle"></div>
                    <section
                        class="tour-card"
                        x-ref="card"
                        x-bind:class="cardStyle === '' && 'tour-card-center'"
                        x-bind:style="cardStyle"
                        x-trap="open"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="tour-title"
                        aria-describedby="tour-text"
                    >
                        <p class="tour-count" aria-live="polite">Passo <span x-text="index + 1"></span> de <span x-text="steps.length"></span></p>
                        <h2 id="tour-title" class="tour-title" x-text="step.title"></h2>
                        <p id="tour-text" class="tour-text" x-text="step.text"></p>
                        <div class="tour-dots" aria-hidden="true">
                            <template x-for="(item, position) in steps" x-bind:key="position">
                                <span class="tour-dot" x-bind:class="position === index && 'tour-dot-on'"></span>
                            </template>
                        </div>
                        <div class="tour-actions">
                            <button type="button" class="btn-quiet text-sm" x-on:click="finish()" x-show="index < steps.length - 1">Pular tour</button>
                            <span class="grow"></span>
                            <button type="button" class="btn-px btn-sm btn-secondary" x-on:click="back()" x-show="index > 0">Voltar</button>
                            <button type="button" class="btn-px btn-sm" x-on:click="next()" x-text="index < steps.length - 1 ? 'Próximo' : 'Entendi'"></button>
                        </div>
                    </section>
                </div>
            </template>
        </div>
    @endif
</div>
