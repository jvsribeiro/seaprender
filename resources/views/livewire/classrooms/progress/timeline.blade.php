{{-- What students did, newest first. Expects $logs, $keyPrefix and, optionally, $showActor. --}}
@php
    $labels = \App\Models\AuditLog::LABELS;
    $icons = ['auth' => 'home', 'classroom' => 'eye', 'enrollment' => 'users', 'post' => 'scroll', 'quiz' => 'star', 'form' => 'clipboard', 'reward' => 'coin', 'live_quiz' => 'trophy', 'trail' => 'trail'];
    $showActor ??= true;
@endphp

<ol class="mt-3 grid gap-2">
    @foreach ($logs as $log)
        @php
            $details = $log->metadata ?? [];
            $title = $log->action === 'classroom.viewed' ? null : ($details['title'] ?? null);
        @endphp
        <li class="flex min-w-0 gap-3 border-2 border-noite/10 bg-creme/50 p-3" wire:key="{{ $keyPrefix }}-{{ $log->id }}">
            <div class="grid size-9 shrink-0 place-items-center border-2 border-noite/10 bg-white">
                <x-pixel :name="$icons[str($log->action)->before('.')->value()] ?? 'check'" :palette="['w' => 'currentColor']" class="w-5 text-azul" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                    <p class="min-w-0 wrap-anywhere">
                        @if ($showActor)
                            <span class="font-semibold">{{ $log->actor?->name ?? 'Conta excluída' }}</span>
                            <span aria-hidden="true">·</span>
                        @endif
                        <span class="font-marca font-semibold text-azul">{{ $labels[$log->action] ?? 'Atividade registrada' }}</span>
                    </p>
                    <time class="text-xs font-semibold text-noite/75" datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->diffForHumans() }}">{{ $log->created_at->format('d/m/Y · H:i') }}</time>
                </div>
                @if (is_string($title) && $title !== '')
                    <p class="wrap-anywhere text-sm">{{ $title }}</p>
                @endif
                @if (is_numeric($details['score'] ?? null) && is_numeric($details['total'] ?? null))
                    <p class="text-sm font-semibold">{{ $details['score'] }} de {{ $details['total'] }} acertos</p>
                @endif
                @if (is_numeric($details['points'] ?? null))
                    <p class="text-sm font-semibold">{{ $details['points'] }} SenaCoins</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
