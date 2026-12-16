<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface">
    <x-ui.page-header
        :title="$formId ? 'Editar formulário' : 'Novo formulário'"
        :breadcrumbs="[$classroom->name => route('classrooms.show', [$classroom, 'aba' => 'formularios'])]"
    />

    <form wire:submit="save" class="grid w-full min-w-0 max-w-4xl gap-5">
        <div class="card grid grid-cols-1 gap-4">
            <x-ui.input name="title" label="Título" maxlength="160" placeholder="Revisão da aula de HTML" />
            <div>
                <label for="description" class="mb-1 block text-sm font-semibold">Orientação para a turma (opcional)</label>
                <textarea id="description" rows="2" maxlength="2000" class="field-input" wire:model="description" @error('description') aria-invalid="true" aria-describedby="description-erro" @enderror></textarea>
                @error('description')
                    <p id="description-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @else
                    <p class="mt-1 text-sm text-noite/70">Aparece no mural e no início do formulário.</p>
                @enderror
            </div>
        </div>

        <x-points-settings
            class="card"
            value-hint="Quem enviar recebe este valor. Nas respostas, você pode dar outro valor depois de ler."
            instant-hint="Assim que o aluno envia as respostas."
            later-hint="Você lê as respostas e dá os SenaCoins para um aluno ou para todos."
        />

        <x-ui.card title="Copiar e colar">
            <label class="timing-option mt-3">
                <input type="checkbox" wire:model.live="allowPaste">
                <span>
                    <span class="block font-semibold">Permitir copiar e colar nas respostas de texto</span>
                    @if ($allowPaste)
                        <span class="block text-sm">Os alunos podem colar texto nas respostas, e elas não recebem o aviso <span class="font-semibold">Possível colagem</span>.</span>
                    @else
                        <span class="block text-sm">Desmarcado, o navegador do aluno bloqueia colar, copiar e arrastar texto. Nenhuma página consegue impedir isso por completo, então a resposta suspeita chega para você com o aviso <span class="font-semibold">Possível colagem</span>.</span>
                    @endif
                </span>
            </label>
        </x-ui.card>

        @error('questions')
            <p class="alert" role="alert">{{ $message }}</p>
        @enderror

        @if ($frozen)
            <x-ui.card title="Perguntas">
                <p class="mt-1 text-sm">Este formulário já tem respostas, por isso as perguntas ficam como estão. Você ainda pode ajustar o título e a orientação.</p>
                <ol class="mt-3 grid gap-3">
                    @foreach ($questions as $index => $question)
                        @php($type = \App\Enums\FormQuestionType::from($question['type']))
                        <li class="min-w-0 border-t-2 border-noite/10 pt-3" wire:key="frozen-question-{{ $index }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.badge tone="muted">{{ $type->label() }}</x-ui.badge>
                                @if ($question['required'])
                                    <x-ui.badge tone="muted">Obrigatória</x-ui.badge>
                                @endif
                            </div>
                            <p class="mt-1 whitespace-pre-line wrap-anywhere font-semibold">{{ $index + 1 }}. {{ $question['prompt'] }}</p>
                            @if ($question['options'])
                                <ul class="mt-1 list-inside list-disc text-sm">
                                    @foreach ($question['options'] as $optionIndex => $option)
                                        <li class="wrap-anywhere" wire:key="frozen-question-{{ $index }}-option-{{ $optionIndex }}">{{ $option }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        @else
            <x-ui.card title="Tipos de pergunta">
                <dl class="mt-2 grid grid-cols-1 gap-x-5 gap-y-2 text-sm sm:grid-cols-2">
                    @foreach ($types as $type)
                        <div wire:key="type-help-{{ $type->value }}">
                            <dt class="font-semibold text-azul">{{ $type->label() }}</dt>
                            <dd>{{ $type->hint() }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            @foreach ($questions as $index => $question)
                @php($type = \App\Enums\FormQuestionType::tryFrom($question['type'] ?? '') ?? \App\Enums\FormQuestionType::Choice)
                <fieldset class="card grid min-w-0 gap-3" wire:key="form-question-{{ $index }}">
                    <legend class="sr-only">Pergunta {{ $index + 1 }}</legend>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="font-marca text-lg font-semibold text-azul" aria-hidden="true">Pergunta {{ $index + 1 }}</p>
                        <div class="flex flex-wrap items-center gap-3">
                            @if ($index > 0)
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="moveQuestion({{ $index }}, -1)">Subir<span class="sr-only"> pergunta {{ $index + 1 }}</span></button>
                            @endif
                            @if ($index < count($questions) - 1)
                                <button type="button" class="btn-quiet text-sm text-azul" wire:click="moveQuestion({{ $index }}, 1)">Descer<span class="sr-only"> pergunta {{ $index + 1 }}</span></button>
                            @endif
                            @if (count($questions) > 1)
                                <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeQuestion({{ $index }})">Remover<span class="sr-only"> pergunta {{ $index + 1 }}</span></button>
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[14rem_minmax(0,1fr)] sm:items-start">
                        <div>
                            <label for="type-{{ $index }}" class="mb-1 block text-sm font-semibold">Tipo de resposta</label>
                            <select id="type-{{ $index }}" class="field-input" wire:model.live="questions.{{ $index }}.type" @error("questions.{$index}.type") aria-invalid="true" aria-describedby="type-{{ $index }}-erro" @enderror>
                                @foreach ($types as $option)
                                    <option value="{{ $option->value }}" wire:key="type-{{ $index }}-{{ $option->value }}">{{ $option->label() }}</option>
                                @endforeach
                            </select>
                            @error("questions.{$index}.type") <p id="type-{{ $index }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <p class="text-sm text-noite/80 sm:mt-7">{{ $type->hint() }}</p>
                    </div>

                    <div>
                        <label for="form-prompt-{{ $index }}" class="mb-1 block text-sm font-semibold">Enunciado</label>
                        <textarea id="form-prompt-{{ $index }}" rows="2" maxlength="1000" class="field-input" wire:model="questions.{{ $index }}.prompt" @error("questions.{$index}.prompt") aria-invalid="true" aria-describedby="form-prompt-{{ $index }}-erro" @enderror></textarea>
                        @error("questions.{$index}.prompt") <p id="form-prompt-{{ $index }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                    </div>

                    @if ($type->hasOptions())
                        <div class="grid gap-2">
                            <p class="text-sm font-semibold">Alternativas</p>
                            @foreach ($question['options'] as $optionIndex => $option)
                                <div wire:key="form-question-{{ $index }}-option-{{ $optionIndex }}">
                                    <div class="flex items-center gap-2">
                                        <span @class(['form-mark', 'form-mark-round' => $type === \App\Enums\FormQuestionType::Choice]) aria-hidden="true"></span>
                                        <input type="text" class="field-input py-2" maxlength="300" aria-label="Alternativa {{ $optionIndex + 1 }} da pergunta {{ $index + 1 }}" wire:model="questions.{{ $index }}.options.{{ $optionIndex }}" @error("questions.{$index}.options.{$optionIndex}") aria-invalid="true" aria-describedby="form-option-{{ $index }}-{{ $optionIndex }}-erro" @enderror>
                                        @if (count($question['options']) > $minOptions)
                                            <button type="button" class="btn-quiet shrink-0 text-sm text-erro" wire:click="removeOption({{ $index }}, {{ $optionIndex }})">Tirar<span class="sr-only"> alternativa {{ $optionIndex + 1 }}</span></button>
                                        @endif
                                    </div>
                                    @error("questions.{$index}.options.{$optionIndex}") <p id="form-option-{{ $index }}-{{ $optionIndex }}-erro" class="mt-1 text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                                </div>
                            @endforeach
                            @error("questions.{$index}.options") <p class="text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                            @if (count($question['options']) < $maxOptions)
                                <div><button type="button" class="btn-quiet text-sm text-azul" wire:click="addOption({{ $index }})">Adicionar alternativa</button></div>
                            @endif
                        </div>
                    @elseif ($type === \App\Enums\FormQuestionType::File)
                        <p class="bg-creme p-3 text-sm">O aluno escolhe um arquivo do celular ou do computador e manda com as respostas. {{ \App\Support\FormFile::help() }} Só você e o aluno que enviou conseguem abrir.</p>
                    @else
                        <p class="bg-creme p-3 text-sm">O aluno escreve até {{ $type->maxLength() }} caracteres. {{ $allowPaste ? 'Copiar e colar estão liberados neste formulário.' : 'Copiar, colar e arrastar texto ficam bloqueados neste campo.' }}</p>
                    @endif

                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" class="size-4 accent-azul" wire:model="questions.{{ $index }}.required">
                        Resposta obrigatória
                    </label>
                    @error("questions.{$index}.required") <p class="text-sm font-medium text-erro" role="alert">{{ $message }}</p> @enderror
                </fieldset>
            @endforeach

            @if (count($questions) < $maxQuestions)
                <div class="card py-3">
                    <p class="text-sm font-semibold">Adicionar pergunta</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($types as $type)
                            <button type="button" class="chip" wire:click="addQuestion('{{ $type->value }}')" wire:key="add-{{ $type->value }}">{{ $type->label() }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif

        <div class="flex flex-wrap items-center gap-3">
            @if ($isDraft)
                <x-ui.button wire:click="saveAndPublish" wire:loading.attr="disabled" wire:target="saveAndPublish,save">Publicar no mural</x-ui.button>
                <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="saveAndPublish,save">Salvar rascunho</x-ui.button>
            @else
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Salvar alterações</x-ui.button>
            @endif
            <x-ui.button variant="secondary" :href="route('classrooms.show', [$classroom, 'aba' => 'formularios'])">Voltar</x-ui.button>
        </div>
    </form>
</x-classroom-theme>
