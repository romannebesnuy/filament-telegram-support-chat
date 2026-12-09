@props(['participant' => null, 'size' => 'md'])

<span {{ $attributes->class(['ftsc-avatar', 'ftsc-avatar-'.$size]) }} aria-hidden="true">
    @if ($participant?->avatarUrl)
        <img src="{{ $participant->avatarUrl }}" alt="" loading="lazy" />
    @else
        {{ $participant?->initials() ?? '?' }}
    @endif
</span>
