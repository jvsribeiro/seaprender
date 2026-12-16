<?php

namespace App\Actions\Aptitudes;

use App\Actions\RecordAuditLog;
use App\Models\Aptitude;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveAptitudes
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Save the list of aptitudes the teacher edited, in the same order, and take the removed ones off the class.
     *
     * A removed aptitude is archived when a trail or a delivered report shows it, so they keep their history, and deleted
     * otherwise. It comes back when the list has it again, by its id or by its name. One that is neither in the list nor
     * removed was added in another tab, and stays.
     *
     * @param  array<int, array{id?: int|null, name: string, description?: ?string}>  $aptitudes
     * @param  list<int>  $removedIds
     *
     * @throws ValidationException
     */
    public function handle(User $teacher, Classroom $classroom, array $aptitudes, array $removedIds = []): void
    {
        Gate::forUser($teacher)->authorize('manageTrail', $classroom);

        if ($aptitudes === [] || count($aptitudes) > Aptitude::MAX_PER_CLASSROOM) {
            throw ValidationException::withMessages(['aptitudes' => 'Informe de 1 a '.Aptitude::MAX_PER_CLASSROOM.' aptidões.']);
        }

        if (collect($aptitudes)->unique(fn (array $entry): string => $this->key($entry['name']))->count() < count($aptitudes)) {
            throw ValidationException::withMessages(['aptitudes' => 'Cada aptidão precisa de um nome diferente.']);
        }

        DB::transaction(function () use ($teacher, $classroom, $aptitudes, $removedIds) {
            $classroom = Classroom::query()->lockForUpdate()->findOrFail($classroom->id);

            if (! $classroom->isActive()) {
                throw ValidationException::withMessages(['aptitudes' => 'Reative a turma para mudar as aptidões.']);
            }

            $known = $classroom->aptitudes()->get()->keyBy('id');
            $unlisted = $known->except(array_column($aptitudes, 'id'))->keyBy(fn (Aptitude $aptitude): string => $this->key($aptitude->name));
            $listed = [];

            foreach (array_values($aptitudes) as $position => $entry) {
                $aptitude = $known->get((int) ($entry['id'] ?? 0)) ?? $unlisted->pull($this->key($entry['name'])) ?? $classroom->aptitudes()->make();
                $aptitude->fill([
                    'name' => trim($entry['name']),
                    'description' => trim((string) ($entry['description'] ?? '')) ?: null,
                    'position' => $position,
                    'archived_at' => null,
                ])->save();

                $listed[] = $aptitude->id;
            }

            $hasReports = $classroom->finalReviews()->exists();

            foreach ($known->only($removedIds)->except($listed)->whereNull('archived_at') as $aptitude) {
                $hasReports || $aptitude->assessments()->exists()
                    ? $aptitude->update(['archived_at' => now()])
                    : $aptitude->delete();
            }

            if ($classroom->aptitudes()->inUse()->count() > Aptitude::MAX_PER_CLASSROOM) {
                throw ValidationException::withMessages(['aptitudes' => 'Outra aba também salvou aptidões, e juntas elas passam de '.Aptitude::MAX_PER_CLASSROOM.'. Abra a lista de novo para escolher.']);
            }

            $this->recordAuditLog->handle($teacher, 'trail.aptitudes_saved', $classroom, [
                'title' => implode(', ', array_map(fn (array $entry): string => trim($entry['name']), $aptitudes)),
            ]);
        });
    }

    /**
     * What makes two names the same for the teacher: spaces around them and capital letters do not count.
     */
    private function key(string $name): string
    {
        return Str::lower(trim($name));
    }
}
