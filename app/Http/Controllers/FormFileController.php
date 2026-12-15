<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\FormResponse;
use App\Support\FormFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FormFileController extends Controller
{
    /**
     * Open a file sent in a form. Only the student who sent it and the teacher of the classroom get it.
     */
    public function __invoke(Request $request, Form $form, FormResponse $response, int $question): StreamedResponse
    {
        Gate::authorize('view', $form->classroom);

        abort_unless($response->user_id === $request->user()->id || Gate::allows('manage', $form->classroom), 404);

        $file = $response->fileAt($question);

        abort_unless($file !== null && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->response(
            $file['path'],
            $file['name'],
            ['Content-Type' => FormFile::contentType($file['name'])],
            FormFile::opensInBrowser($file['name']) ? 'inline' : 'attachment',
        );
    }
}
