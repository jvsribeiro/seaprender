@use('App\Support\ActivityLink')

{{-- A student may get the link of an activity before entering the class. Nothing here says whether the activity exists. --}}
@if (auth()->user()?->isStudent() && request()->routeIs(ActivityLink::ROUTES))
    <x-error-page code="404" title="Esta atividade não abriu" text="Ela saiu do ar ou você ainda não está na turma. Entre na turma com o código do professor e abra o link de novo. Se você já pediu para entrar, é só esperar a aprovação.">
        <a class="btn-px" href="{{ route('classrooms.browse') }}">Entrar em uma turma</a>
    </x-error-page>
@else
    <x-error-page code="404" title="Página não encontrada" text="Este endereço não existe ou você não tem acesso a ele." />
@endif
