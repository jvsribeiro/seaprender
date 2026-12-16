<div>
    <x-ui.page-header
        :title="$classroomId ? 'Editar turma' : 'Nova turma'"
        :breadcrumbs="['Turmas' => route('classrooms.index')]"
    />

    <form wire:submit="save" class="grid w-full min-w-0 max-w-4xl gap-5">
        <div class="card grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-ui.input name="name" label="Nome da turma" maxlength="120" /></div>
            <x-ui.input name="course" label="Curso" maxlength="120" />
            <x-ui.input name="curricular_unit" label="Unidade curricular" maxlength="120" />

            <div>
                <label for="period" class="mb-1 block text-sm font-semibold">Período</label>
                <select id="period" class="field-input" wire:model="period" @error('period') aria-invalid="true" aria-describedby="period-erro" @enderror>
                    @foreach ($periods as $option)
                        <option value="{{ $option }}" wire:key="period-{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
                @error('period') <p id="period-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
            </div>

            <div class="hidden sm:block"></div>
            <x-ui.input name="starts_on" label="Início" type="date" />
            <x-ui.input name="ends_on" label="Término" type="date" />
        </div>

        <x-ui.card>
            <div class="flex items-start gap-3">
                <x-pixel name="lens" class="w-9 shrink-0" on-light />
                <div>
                    <h2 class="font-marca text-xl font-semibold text-azul">Quem encontra a turma</h2>
                    <p class="mt-1 text-sm">Em qualquer caso, o aluno entra com o código ou o link de convite, e você aprova a entrada na aba Aprovação de alunos.</p>
                </div>
            </div>
            <div class="mt-4 flex items-start gap-3">
                <input id="is_public" type="checkbox" class="mt-1 size-5 shrink-0 accent-azul" wire:model="is_public" aria-describedby="is_public-dica">
                <div>
                    <label for="is_public" class="block font-semibold">Turma pública</label>
                    <p id="is_public-dica" class="text-sm text-noite/80">Aparece em "Procurar turmas" para todos os alunos. Desmarcada, a turma fica privada: só chega nela quem recebe o código ou o link.</p>
                </div>
            </div>
            @error('is_public') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <div class="flex items-start gap-3">
                <x-pixel name="trail" class="w-9 shrink-0" on-light />
                <div>
                    <h2 class="font-marca text-xl font-semibold text-azul">Trilha de aptidões</h2>
                    <p class="mt-1 text-sm">Durante o curso, você avalia e comenta as aptidões de cada aluno, e no fim entrega um relatório.</p>
                </div>
            </div>
            <div class="mt-4 flex items-start gap-3">
                <input id="trail_enabled" type="checkbox" class="mt-1 size-5 shrink-0 accent-azul" wire:model="trail_enabled" aria-describedby="trail_enabled-dica">
                <div>
                    <label for="trail_enabled" class="block font-semibold">Usar a trilha nesta turma</label>
                    <p id="trail_enabled-dica" class="text-sm text-noite/80">Desmarcada, a aba Trilha e os relatórios somem para você e para os alunos. As avaliações ficam guardadas e voltam se você ligar de novo.</p>
                </div>
            </div>
            @error('trail_enabled') <p class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <div class="flex items-start gap-3">
                <x-pixel name="star" class="w-9 shrink-0" />
                <div>
                    <h2 class="font-marca text-xl font-semibold text-azul">Tema da turma</h2>
                    <p class="mt-1 text-sm">Escolha a aparência do fundo, do cabeçalho e dos cartões desta turma.</p>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="theme_palette" class="mb-1 block text-sm font-semibold">Paleta</label>
                    <select id="theme_palette" class="field-input" wire:model.live="theme_palette" @error('theme_palette') aria-invalid="true" aria-describedby="theme_palette-erro" @enderror>
                        @foreach ($palettes as $key => $palette)
                            <option value="{{ $key }}" wire:key="palette-{{ $key }}">{{ $palette['label'] }}</option>
                        @endforeach
                        <option value="custom">Montar meu tema</option>
                    </select>
                    @error('theme_palette') <p id="theme_palette-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="theme_pattern" class="mb-1 block text-sm font-semibold">Padrão de fundo</label>
                    <select id="theme_pattern" class="field-input" wire:model.live="theme_pattern" @error('theme_pattern') aria-invalid="true" aria-describedby="theme_pattern-erro" @enderror>
                        @foreach ($patterns as $key => $pattern)
                            <option value="{{ $key }}" wire:key="pattern-{{ $key }}">{{ $pattern['label'] }}</option>
                        @endforeach
                    </select>
                    @error('theme_pattern') <p id="theme_pattern-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($theme_palette === 'custom')
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach (['theme_base' => ['Cor principal', $preview['base']], 'theme_accent' => ['Cor de destaque', $preview['accent']]] as $field => [$label, $value])
                        <div wire:key="custom-color-{{ $field }}">
                            <label for="{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                            <div class="flex items-center gap-3">
                                <input id="{{ $field }}" type="color" class="size-11 cursor-pointer border-2 border-noite bg-white p-1" wire:model.live="{{ $field }}" value="{{ $value }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-erro" @enderror>
                                <code class="text-sm font-semibold">{{ $value }}</code>
                            </div>
                            @error($field) <p id="{{ $field }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            @endif

            <p class="mb-2 mt-5 text-xs font-bold uppercase tracking-wider text-noite/75">Prévia do cabeçalho</p>
            <x-classroom-theme :theme="$preview">
                <section class="hero classroom-theme-hero">
                    <x-pixel :name="$preview['sprite']" :palette="['w' => $preview['accent']]" class="absolute right-7 top-1/2 hidden w-16 -translate-y-1/2 sm:block" />
                    <div class="relative max-w-xl sm:pr-20">
                        <p class="text-sm font-bold uppercase tracking-wider text-white/90">{{ $preview['label'] }}</p>
                        <p class="mt-1 wrap-anywhere font-marca text-2xl font-semibold">{{ $name ?: 'Nome da turma' }}</p>
                        <p class="mt-2 text-sm text-white/90">{{ $patterns[$preview['pattern']]['label'] }}</p>
                    </div>
                </section>
            </x-classroom-theme>
        </x-ui.card>

        <div><x-ui.button type="submit">Salvar turma</x-ui.button></div>
    </form>
</div>
