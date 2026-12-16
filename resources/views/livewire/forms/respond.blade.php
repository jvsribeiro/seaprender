@use('App\Enums\FormQuestionType')
@use('App\Support\FormFile')
@use('App\Support\UploadLimit')

@php
    $hasText = $questions->contains(fn (array $question) => $question['type']->isText());
    $allowPaste = $form->allow_paste;
@endphp

<x-classroom-theme :theme="$classroom->theme()" class="classroom-surface form-surface grid min-w-0 grid-cols-1 gap-5">
    <div>
        <x-ui.breadcrumbs :title="$form->title" :items="[$classroom->name => route('classrooms.show', [$classroom, 'aba' => 'formularios'])]" />
        <x-ui.hero :title="$form->title" :subtitle="$form->description" :pixel="false" :theme="$classroom->theme()" />
    </div>

    @if ($response)
        <div class="card flex items-center gap-4" role="status">
            <x-pixel name="check" class="w-12 shrink-0" on-light />
            <div class="min-w-0">
                <p class="font-marca text-xl font-semibold text-azul">Respostas enviadas</p>
                <p class="mt-1 text-sm">Enviado em {{ $response->created_at->format('d/m/Y · H:i') }}. Abaixo está o que você respondeu.</p>
            </div>
        </div>
    @elseif ($canManage)
        <div class="card flex flex-wrap items-center justify-between gap-3 py-3">
            <p class="min-w-0 flex-1 basis-64 font-medium">
                Esta é a visão do professor. Os alunos veem as mesmas perguntas, com os campos para responder e o botão de enviar.
                @if ($form->isDraft())
                    O formulário ainda é um rascunho e só aparece para a turma depois de publicado.
                @endif
            </p>
            @unless ($form->isDraft())
                <x-ui.button variant="secondary" :href="route('forms.results', $form)">Ver respostas</x-ui.button>
            @endunless
        </div>
    @elseif (! $classroom->isActive())
        <p class="card py-3 font-medium" role="status">A turma foi encerrada e este formulário não recebe mais respostas.</p>
    @elseif (! $form->isPublished())
        <p class="card py-3 font-medium" role="status">Este formulário foi encerrado e não recebe mais respostas.</p>
    @elseif ($canAnswer)
        <div class="card py-3 text-sm">
            <p class="font-semibold text-azul">Antes de começar</p>
            <ul class="mt-1 list-inside list-disc">
                <li>As perguntas marcadas como obrigatórias precisam de resposta.</li>
                <li>Você envia uma vez só. Revise tudo antes de enviar.</li>
                @if ($hasText && $allowPaste)
                    <li>Neste formulário o professor liberou copiar e colar nos campos de texto.</li>
                @elseif ($hasText)
                    <li>Nos campos de texto só vale o que for digitado: colar e arrastar texto ficam bloqueados, e as tentativas aparecem para o professor.</li>
                @endif
            </ul>
        </div>
    @endif

    <form wire:submit="submit" class="grid grid-cols-1 gap-5">
        @foreach ($questions as $index => $question)
            @php
                $type = $question['type'];
                $answer = $response?->answers[$index] ?? null;
                $chosen = $type->hasOptions() ? collect($answer)->map(fn (mixed $option): int => (int) $option)->all() : [];
            @endphp
            <fieldset class="card min-w-0" wire:key="form-question-{{ $index }}" aria-describedby="form-prompt-{{ $index }}">
                <legend class="sr-only">Pergunta {{ $loop->iteration }}</legend>
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-azul">
                    <span aria-hidden="true">Pergunta {{ $loop->iteration }} de {{ $loop->count }}</span>
                    <span class="font-medium text-noite/75">{{ $type->label() }}</span>
                    @if ($question['required'])
                        <x-ui.badge tone="muted">Obrigatória</x-ui.badge>
                    @endif
                </p>
                <div class="mt-1 flex items-start justify-between gap-3">
                    <p id="form-prompt-{{ $index }}" class="min-w-0 whitespace-pre-line wrap-anywhere font-marca text-lg font-semibold">{{ $question['prompt'] }}</p>
                    <x-accessibility.listen :target="'form-prompt-'.$index.' form-options-'.$index" :label="'a pergunta '.$loop->iteration" class="shrink-0" />
                </div>

                @if ($type->hasOptions())
                    @if ($canAnswer && $type === FormQuestionType::Multiple)
                        <p class="mt-1 text-sm text-noite/75">Marque todas as que valem.</p>
                    @endif
                    <div id="form-options-{{ $index }}" class="mt-3 grid gap-2">
                        @foreach ($question['options'] as $optionIndex => $option)
                            @if ($canAnswer)
                                <label class="option cursor-pointer" wire:key="form-option-{{ $index }}-{{ $optionIndex }}">
                                    @if ($type === FormQuestionType::Choice)
                                        <input type="radio" class="size-5 shrink-0 accent-azul" name="form-question-{{ $index }}" value="{{ $optionIndex }}" wire:model="answers.{{ $index }}" @required($question['required'])>
                                    @else
                                        <input type="checkbox" class="size-5 shrink-0 accent-azul" value="{{ $optionIndex }}" wire:model="answers.{{ $index }}" @error("answers.{$index}") aria-invalid="true" aria-describedby="form-error-{{ $index }}" @enderror>
                                    @endif
                                    <span class="min-w-0 wrap-anywhere">{{ $option }}</span>
                                </label>
                            @else
                                @php
                                    $marked = $response && $answer !== null && in_array($optionIndex, $chosen, true);
                                @endphp
                                <p @class(['option', 'form-option-chosen' => $marked]) wire:key="form-option-{{ $index }}-{{ $optionIndex }}">
                                    <span @class(['form-mark', 'form-mark-round' => $type === FormQuestionType::Choice, 'form-mark-on' => $marked]) aria-hidden="true"></span>
                                    <span class="min-w-0 wrap-anywhere">{{ $option }}</span>
                                    @if ($marked)
                                        <span class="ml-auto shrink-0 text-sm font-semibold">Sua resposta</span>
                                    @endif
                                </p>
                            @endif
                        @endforeach
                    </div>
                    @if ($response && ($answer === null || $answer === []))
                        <p class="mt-2 text-sm text-noite/75">Você deixou esta pergunta sem resposta.</p>
                    @endif
                @elseif ($type === FormQuestionType::File && $canAnswer)
                    @php($file = $files[$index] ?? null)
                    <div class="mt-3" x-data="fileAnswer({{ $index }}, {{ FormFile::maxKilobytes() }})" x-bind="guard">
                        <label for="form-answer-{{ $index }}" class="mb-1 block text-sm font-semibold">{{ $file ? 'Trocar o arquivo' : 'Escolha o arquivo' }}<span class="sr-only"> da pergunta {{ $loop->iteration }}</span></label>
                        <input
                            id="form-answer-{{ $index }}"
                            type="file"
                            class="field-input"
                            accept="{{ FormFile::accept() }}"
                            wire:model="files.{{ $index }}"
                            aria-describedby="form-prompt-{{ $index }} form-help-{{ $index }} @error("answers.{$index}") form-error-{{ $index }} @enderror @error("files.{$index}") form-file-error-{{ $index }} @enderror"
                            @required($question['required'] && ! $file)
                            @if ($errors->hasAny(["answers.{$index}", "files.{$index}"])) aria-invalid="true" @endif
                        >
                        <p id="form-help-{{ $index }}" class="mt-1 text-sm text-noite/75">{{ FormFile::help() }}</p>
                        <p class="mt-2 text-sm font-medium text-erro" role="alert" x-show="tooBig" x-cloak>O arquivo <span class="wrap-anywhere" x-text="tooBig"></span> passou do limite de {{ FormFile::limit() }}. Escolha um menor.</p>
                        <p class="mt-2 text-sm font-semibold" role="status" wire:loading wire:target="files.{{ $index }}">Enviando o arquivo…</p>
                        @if ($file)
                            <div class="form-file mt-3" role="status" wire:loading.remove wire:target="files.{{ $index }}">
                                <x-pixel name="check" class="w-8 shrink-0" on-light />
                                <p class="min-w-0 flex-1 basis-48 wrap-anywhere"><span class="font-semibold">{{ $file->getClientOriginalName() }}</span> <span class="text-sm">({{ UploadLimit::size($file->getSize()) }}) está pronto. Clique em Enviar respostas para entregar.</span></p>
                                <button type="button" class="btn-quiet text-sm text-erro" wire:click="removeFile({{ $index }})" x-on:click="clear()">Tirar arquivo</button>
                            </div>
                        @endif
                        @error("files.{$index}")
                            <p id="form-file-error-{{ $index }}" class="mt-2 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @elseif ($type === FormQuestionType::File && $response)
                    @if ($response->fileAt($index))
                        <x-form-file class="mt-3" :response="$response" :index="$index" preview />
                    @else
                        <p class="mt-2 text-sm text-noite/75">Você deixou esta pergunta sem arquivo.</p>
                    @endif
                @elseif ($type === FormQuestionType::File)
                    <p class="mt-3 bg-creme p-3 text-sm">Campo para o aluno enviar um arquivo. {{ FormFile::help() }}</p>
                @elseif ($canAnswer)
                    <div class="mt-3" x-data="{{ $allowPaste ? 'freeText' : 'typedOnly('.$index.')' }}">
                        <label for="form-answer-{{ $index }}" class="sr-only">Sua resposta para a pergunta {{ $loop->iteration }}</label>
                        <textarea
                            id="form-answer-{{ $index }}"
                            x-bind="field"
                            rows="{{ $type === FormQuestionType::Essay ? 9 : 3 }}"
                            maxlength="{{ $type->maxLength() }}"
                            class="field-input"
                            autocomplete="off"
                            wire:model="answers.{{ $index }}"
                            aria-describedby="form-prompt-{{ $index }} form-help-{{ $index }} @error("answers.{$index}") form-error-{{ $index }} @enderror"
                            @required($question['required'])
                            @error("answers.{$index}") aria-invalid="true" @enderror
                        ></textarea>
                        <div class="mt-1 flex flex-wrap justify-between gap-x-4 gap-y-1 text-sm text-noite/75">
                            <p id="form-help-{{ $index }}">{{ $allowPaste ? 'Você pode digitar ou colar o texto.' : 'Só texto digitado: colar, copiar e arrastar ficam bloqueados.' }}</p>
                            <p><span x-text="length">0</span> de {{ $type->maxLength() }} caracteres</p>
                        </div>
                        @unless ($allowPaste)
                            <p role="status"><span class="form-typed-notice" x-show="notice" x-cloak>Aqui só vale texto digitado.</span></p>
                        @endunless
                    </div>
                @elseif ($response)
                    @if (is_string($answer) && $answer !== '')
                        <p class="mt-3 whitespace-pre-line wrap-anywhere bg-creme p-3">{{ $answer }}</p>
                    @else
                        <p class="mt-2 text-sm text-noite/75">Você deixou esta pergunta sem resposta.</p>
                    @endif
                @else
                    <p class="mt-3 bg-creme p-3 text-sm">Campo de texto com até {{ $type->maxLength() }} caracteres, {{ $allowPaste ? 'com copiar e colar liberados' : 'só digitado' }}.</p>
                @endif

                @error("answers.{$index}")
                    <p id="form-error-{{ $index }}" class="mt-2 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
                @error("answers.{$index}.*")
                    <p class="mt-2 text-sm font-medium text-erro" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>
        @endforeach

        @if ($canAnswer)
            @error('answers')
                <p class="alert" role="alert">{{ $message }}</p>
            @enderror
            @if ($errors->isNotEmpty() && ! $errors->has('answers'))
                <p class="alert" role="alert">Algumas respostas precisam de atenção. Revise as perguntas marcadas e envie de novo.</p>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="{{ $uploads }}">Enviar respostas</x-ui.button>
                <p class="text-sm text-noite/75">Depois de enviar não dá para alterar.</p>
            </div>
        @endif
    </form>

    <div>
        <x-ui.button variant="secondary" :href="route('classrooms.show', [$classroom, 'aba' => 'formularios'])">Voltar para a turma</x-ui.button>
    </div>
</x-classroom-theme>
