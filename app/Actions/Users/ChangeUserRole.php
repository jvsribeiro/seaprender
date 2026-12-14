<?php

namespace App\Actions\Users;

use App\Actions\RecordAuditLog;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChangeUserRole
{
    public function __construct(private RecordAuditLog $recordAuditLog) {}

    /**
     * Change the role of an account. The system has a single administrator, so nobody else becomes one
     * while that account exists. A teacher has the area they teach in; the other roles have none.
     *
     * @param  ?string  $teachingArea  Area of a teacher. Null keeps the area the teacher already has.
     *
     * @throws ValidationException
     */
    public function handle(?User $actor, User $user, UserRole $role, ?string $teachingArea = null): void
    {
        if ($actor?->is($user)) {
            throw ValidationException::withMessages(['role' => 'Você não pode alterar o próprio perfil.']);
        }

        DB::transaction(function () use ($actor, $user, $role, $teachingArea) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($actor !== null && $role !== $user->role) {
                $this->ensureConfirmed($user, $role);
            }

            if ($role === UserRole::Admin && User::query()->where('role', UserRole::Admin)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Já existe um administrador. O sistema tem um só.']);
            }

            $previousRole = $user->role;
            $previousArea = $user->teaching_area;

            $user->role = $role;
            $user->teaching_area = match (true) {
                $role !== UserRole::Teacher => null,
                $teachingArea !== null => Str::squish($teachingArea) ?: null,
                default => $previousArea,
            };
            $user->save();

            if ($previousRole !== $role) {
                $this->recordAuditLog->handle($actor, 'user.role_changed', $user, array_filter([
                    'name' => $user->name,
                    'from' => $previousRole->value,
                    'to' => $role->value,
                    'area' => $user->teaching_area,
                ]));
            } elseif ($previousArea !== $user->teaching_area) {
                $this->recordAuditLog->handle($actor, 'user.teaching_area_changed', $user, [
                    'name' => $user->name,
                    'from' => $previousArea,
                    'to' => $user->teaching_area,
                ]);
            }
        });
    }

    /**
     * A new account becomes a teacher or the administrator only after it confirms the e-mail.
     *
     * @throws ValidationException
     */
    public function ensureConfirmed(User $user, UserRole $role): void
    {
        if ($role !== UserRole::Student && ! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['role' => 'Esta conta ainda não confirmou o e-mail. O perfil muda depois que a pessoa clicar no link que recebeu.']);
        }
    }
}
