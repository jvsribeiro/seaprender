<?php

namespace App\Policies;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The teacher runs the class and the students take part in it. The administrator creates nothing:
 * they see every class, read its reports and decide when it closes, reopens or is deleted.
 */
class ClassroomPolicy
{
    public function view(User $user, Classroom $classroom): Response
    {
        return $user->isAdmin() || $this->teaches($user, $classroom) || $this->attends($user, $classroom)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isTeacher();
    }

    public function enroll(User $user): bool
    {
        return $user->isStudent();
    }

    /**
     * Run the class: publish, create activities, give points and change the roster. Only its teacher does it.
     */
    public function manage(User $user, Classroom $classroom): Response
    {
        if ($this->teaches($user, $classroom)) {
            return Response::allow();
        }

        return $user->isAdmin() || $this->attends($user, $classroom) ? Response::deny() : Response::denyAsNotFound();
    }

    /**
     * Look after the class: read its reports, close it, reopen it and delete it. The teacher and the administrator do it.
     */
    public function oversee(User $user, Classroom $classroom): Response
    {
        if ($user->isAdmin() || $this->teaches($user, $classroom)) {
            return Response::allow();
        }

        return $this->attends($user, $classroom) ? Response::deny() : Response::denyAsNotFound();
    }

    /**
     * Read the trail of one student. Each student reads their own and nobody reads the trail of a classmate.
     */
    public function viewTrail(User $user, Classroom $classroom, int $studentId): Response
    {
        return $user->id === $studentId ? $this->view($user, $classroom) : $this->oversee($user, $classroom);
    }

    private function teaches(User $user, Classroom $classroom): bool
    {
        return $user->isTeacher() && $classroom->teacher_id === $user->id;
    }

    private function attends(User $user, Classroom $classroom): bool
    {
        return $classroom->activeEnrollments()->where('user_id', $user->id)->exists();
    }
}
