<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\GuidedTours;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Guided tour of the current page. It opens by itself only on the user's first visit.
 */
class Tour extends Component
{
    #[Locked]
    public string $tour = '';

    #[Locked]
    public bool $autostart = false;

    public function mount(?string $name = null): void
    {
        $this->tour = $name !== null && GuidedTours::exists($name) ? $name : '';
        $this->autostart = $this->tour !== '' && ! $this->user()->hasSeenTour($this->tour);
    }

    #[Renderless]
    public function finish(): void
    {
        if (GuidedTours::exists($this->tour)) {
            $this->user()->markTourSeen($this->tour);
        }
    }

    public function render(): View
    {
        return view('livewire.tour', ['steps' => GuidedTours::steps($this->tour)]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
