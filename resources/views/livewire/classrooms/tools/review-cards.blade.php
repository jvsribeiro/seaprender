<div class="card">
    @include('livewire.classrooms.tools.header', [
        'description' => 'Escreva uma pergunta na frente e a resposta no verso. O aluno vira os cartões no mural e separa os que ainda não sabe, e você vê quais são.',
    ])

    <livewire:classrooms.review-cards-editor :classroom="$classroom" :key="'review-cards-editor-'.$classroom->id" />
</div>
