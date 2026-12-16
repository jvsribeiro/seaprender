<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The address a teacher sends outside the app, such as in Teams. The place of a post on the mural is the #post-… at
 * the end of an address, which the login page loses on the way, so the link carries the post in the path instead.
 */
class PostLinkController extends Controller
{
    public function __invoke(Request $request, Post $post): RedirectResponse
    {
        Gate::authorize('view', $post->classroom);

        // The login and the confirmation of the e-mail leave a message for the next page, and this one is only a stop.
        $request->session()->reflash();

        return redirect()->to(route('classrooms.show', $post->classroom_id).'#post-'.$post->id);
    }
}
