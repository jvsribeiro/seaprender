<?php

namespace App\Livewire\Classrooms;

use App\Models\Post;

/**
 * Goes back to the mural after a tool publishes there, with the link of the activity ready to copy.
 */
trait ReturnsToMural
{
    private function returnToMural(Post $post, string $message): void
    {
        session()->put('toast', $message);
        session()->put('toast-link', $post->shareUrl());

        $this->redirect(route('classrooms.show', $this->classroom), navigate: true);
    }
}
