<?php

namespace App\Livewire\Admin;

use App\Actions\Settings\SetEmailConfirmation;
use App\Actions\Settings\SetLessonAssistant;
use App\Actions\Users\ChangeUserRole;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use App\Support\EmailConfirmation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Usuários')]
class Users extends Component
{
    use WithPagination;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'sem-acesso', except: false)]
    public bool $neverAccessed = false;

    /** Account whose teaching area is being filled in: someone becoming a teacher, or a teacher. */
    public ?int $areaUserId = null;

    public string $area = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'neverAccessed'], true)) {
            $this->resetPage();
        }
    }

    public function changeRole(int $userId, string $role, ChangeUserRole $changeUserRole): void
    {
        Gate::authorize('administer');

        Validator::make(['role' => $role], ['role' => ['required', new Enum(UserRole::class)]])->validate();

        $user = User::findOrFail($userId);
        $role = UserRole::from($role);
        if ($role !== $user->role) {
            $changeUserRole->ensureConfirmed($user, $role);
        }

        // A new teacher needs the area they teach in, so the role only changes once the admin fills it in.
        if ($role === UserRole::Teacher && ! $user->isTeacher() && ! $user->is($this->actor())) {
            $this->editArea($user->id);

            return;
        }

        $changeUserRole->handle($this->actor(), $user, $role);
        $this->closeArea();

        $this->dispatch('toast', message: 'Perfil alterado.');
    }

    public function editArea(int $userId): void
    {
        Gate::authorize('administer');

        $user = User::findOrFail($userId);

        $this->areaUserId = $user->id;
        $this->area = (string) $user->teaching_area;
        $this->resetValidation();
    }

    public function saveArea(ChangeUserRole $changeUserRole): void
    {
        Gate::authorize('administer');

        $this->validate(
            ['area' => ['required', 'string', 'max:100']],
            ['area.required' => 'Informe a área em que a pessoa dá aula.'],
            ['area' => 'área'],
        );

        $user = User::findOrFail($this->areaUserId);
        $wasTeacher = $user->isTeacher();

        $changeUserRole->handle($this->actor(), $user, UserRole::Teacher, $this->area);
        $this->closeArea();

        $this->dispatch('toast', message: $wasTeacher ? 'Área atualizada.' : 'Perfil alterado para professor.');
    }

    public function closeArea(): void
    {
        $this->reset('areaUserId', 'area');
        $this->resetValidation('area');
    }

    public function setEmailConfirmation(bool $required, SetEmailConfirmation $setEmailConfirmation): void
    {
        $setEmailConfirmation->handle($this->actor(), $required);

        $this->dispatch('toast', message: $required
            ? 'Confirmação de e-mail ligada. Quem criar conta precisa clicar no link do e-mail.'
            : 'Confirmação de e-mail desligada. Quem criar conta entra direto.');
    }

    public function setAssistant(bool $enabled, SetLessonAssistant $setLessonAssistant): void
    {
        $setLessonAssistant->handle($this->actor(), $enabled);

        $this->dispatch('toast', message: $enabled
            ? 'IA ligada para os professores.'
            : 'IA desligada para todos os professores.');
    }

    public function render(AssistantAccess $access): View
    {
        Gate::authorize('administer');

        return view('livewire.admin.users', [
            'roles' => UserRole::cases(),
            'emailConfirmation' => EmailConfirmation::required(),
            'assistant' => $access->isOnForSite(),
            'assistantConnected' => $access->isConnected(),
            'areaSuggestions' => $this->areaUserId === null ? collect() : $this->areaSuggestions(),
            'users' => User::query()
                ->when($this->neverAccessed, fn ($query) => $query->whereNull('last_seen_at'))
                ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('name', "%{$this->search}%")
                    ->orWhereLike('email', "%{$this->search}%")
                    ->orWhereLike('teaching_area', "%{$this->search}%")))
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25),
        ]);
    }

    /**
     * Areas already given to teachers and the courses of the classrooms, so the same area keeps the same name.
     *
     * @return Collection<int, string>
     */
    private function areaSuggestions(): Collection
    {
        return User::query()->whereNotNull('teaching_area')->distinct()->pluck('teaching_area')
            ->merge(Classroom::query()->distinct()->pluck('course'))
            ->filter()->unique()->sort()->values();
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
