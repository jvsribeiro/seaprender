<?php

namespace App\Livewire\Account;

use App\Actions\Users\SetAssistantPreference;
use App\Models\User;
use App\Support\Ai\AssistantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Switch of the account menu where a teacher turns the AI on or off for themselves.
 */
class AssistantSwitch extends Component
{
    public function setEnabled(bool $enabled, SetAssistantPreference $setAssistantPreference): void
    {
        $setAssistantPreference->handle($this->teacher(), $enabled);

        $this->dispatch('assistant-changed');
        $this->dispatch('toast', message: $enabled
            ? 'IA ligada. Os botões de IA voltaram para as suas telas.'
            : 'IA desligada. Os botões de IA saíram das suas telas.');
    }

    public function render(AssistantAccess $access): View
    {
        return view('livewire.account.assistant-switch', [
            'enabled' => $this->teacher()->ai_enabled,
            'onForSite' => $access->isOnForSite(),
            'connected' => $access->isConnected(),
        ]);
    }

    private function teacher(): User
    {
        /** @var User */
        return Auth::user();
    }
}
