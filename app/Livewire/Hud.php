<?php

namespace App\Livewire;

use App\Models\User;
use App\Notifications\ClassroomNotice;
use App\Support\StudentPoints;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Corner of every page: the points of a student and the bell with the latest notices.
 */
class Hud extends Component
{
    private const NOTICES = 8;

    /** Time of the newest notice the person already knows about: older ones only wait in the bell. */
    #[Locked]
    public ?string $seenUntil = null;

    public function mount(): void
    {
        $this->seenUntil = $this->newestNoticeAt();
    }

    /**
     * Points earned on the page show up at once instead of waiting for the next check.
     * The page already told the student, so the new notice joins the bell quietly.
     */
    #[On('points-earned')]
    #[On('points-changed')]
    public function refreshPoints(): void
    {
        $this->seenUntil = $this->newestNoticeAt();
    }

    /**
     * Runs every few seconds while the page is visible. Points given by the teacher, new activities and
     * redemption requests show up in the corner and in a toast, without reloading. It never plays a sound.
     */
    public function checkNotices(): void
    {
        $fresh = $this->user()->unreadNotifications()
            ->when($this->seenUntil, fn ($query) => $query->where('created_at', '>', $this->seenUntil))
            ->get();

        if ($fresh->isEmpty()) {
            return;
        }

        $this->seenUntil = $this->newestNoticeAt();
        $newest = $fresh->sortByDesc('created_at')->first();
        $this->dispatch('toast', message: $fresh->count() === 1
            ? trim(($newest->data['title'] ?? '').' · '.($newest->data['body'] ?? ''), ' ·')
            : $fresh->count().' avisos novos no sininho.');

        if ($fresh->contains(fn ($notice): bool => ($notice->data['kind'] ?? null) === ClassroomNotice::POINTS)) {
            $this->dispatch('points-arrived');
        }
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /**
     * Mark the notice as read and open the page it points to. Every notice links inside the platform.
     */
    public function openNotice(string $noticeId): void
    {
        $notice = $this->user()->notifications()->findOrFail($noticeId);
        $notice->markAsRead();

        $url = (string) ($notice->data['url'] ?? '');
        $internal = str_starts_with($url, '/') && ! str_starts_with($url, '//');

        $this->redirect($internal ? $url : route('dashboard'), navigate: $internal && ! str_contains($url, '#'));
    }

    public function render(): View
    {
        $user = $this->user();
        $balances = $user->isStudent()
            ? StudentPoints::balances($user)->filter(fn (array $row): bool => $row['classroom']->isActive())->values()
            : collect();

        return view('livewire.hud', [
            'isStudent' => $user->isStudent(),
            'balances' => $balances,
            'total' => $balances->sum('balance'),
            'recent' => $balances->sum('recent'),
            'unread' => $user->unreadNotifications()->count(),
            'notices' => $user->notifications()->limit(self::NOTICES)->get(),
        ]);
    }

    private function newestNoticeAt(): ?string
    {
        return $this->user()->notifications()->max('created_at');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
