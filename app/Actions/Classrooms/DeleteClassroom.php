<?php

namespace App\Actions\Classrooms;

use App\Actions\RecordAuditLog;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a closed class for good: mural and files, quizzes, forms, games, aptitude trails, points, prizes,
 * enrollments and the notices about it. The audit trail keeps one line with the name of the class.
 */
class DeleteClassroom
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, Classroom $classroom): void
    {
        Gate::forUser($actor)->authorize('oversee', $classroom);

        $files = DB::transaction(function () use ($actor, $classroom): array {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);

            if ($classroom->isActive()) {
                throw ValidationException::withMessages(['deleteConfirmation' => 'Encerre a turma antes de excluir.']);
            }

            $files = $classroom->posts()->whereNotNull('file_path')->pluck('file_path')->all();

            $this->recordAuditLog->handle($actor, 'classroom.deleted', $classroom, [
                'name' => $classroom->name,
                'students' => $classroom->activeEnrollments()->count(),
            ]);

            DB::table('notifications')->where('data->classroom_id', $classroom->id)->delete();
            $classroom->enrollments()->delete();
            $classroom->delete();

            return $files;
        });

        // Files go only after the rows: a failed transaction never leaves posts pointing to missing files.
        Storage::disk('local')->delete($files);
        Storage::disk('local')->deleteDirectory("classrooms/{$classroom->id}");
    }
}
