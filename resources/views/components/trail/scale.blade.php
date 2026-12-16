@use('App\Enums\AptitudeLevel')

<dl {{ $attributes->class('trail-scale') }}>
    @foreach (AptitudeLevel::cases() as $level)
        <div>
            <dt class="flex items-center gap-2 font-semibold"><x-trail.cell :level="$level" bare /> {{ $level->label() }}</dt>
            <dd class="mt-1 text-sm">{{ $level->description() }}</dd>
        </div>
    @endforeach
</dl>
