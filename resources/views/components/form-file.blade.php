@props(['response', 'index', 'preview' => false])

@php
    $file = $response->fileAt($index);
    $url = route('forms.file', [$response->form_id, $response, $index]);
    $opens = \App\Support\FormFile::opensInBrowser($file['name']);
@endphp

{{-- File sent in a form answer. The link only works for the student who sent it and the teacher of the classroom. --}}
<div {{ $attributes->merge(['class' => 'form-file']) }}>
    @if ($preview && \App\Support\FormFile::isImage($file['name']))
        <a class="form-file-picture" href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="Imagem enviada: {{ $file['name'] }} (abre em nova aba)" loading="lazy"></a>
    @endif
    <x-pixel name="clipboard" class="w-8 shrink-0" on-light />
    <p class="min-w-0 flex-1 basis-48 wrap-anywhere"><span class="font-semibold">{{ $file['name'] }}</span> <span class="text-sm">({{ \App\Support\UploadLimit::size($file['size']) }})</span></p>
    <a class="btn-px btn-sm btn-secondary" href="{{ $url }}" @if ($opens) target="_blank" rel="noopener" @endif>{{ $opens ? 'Abrir' : 'Baixar' }}<span class="sr-only"> {{ $file['name'] }}{{ $opens ? ' (abre em nova aba)' : '' }}</span></a>
</div>
