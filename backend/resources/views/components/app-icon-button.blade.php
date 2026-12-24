{{-- Un bouton qui n'a qu'une image. --}}
@props(['icon', 'label', 'type' => 'button', 'href' => null, 'disabled' => false, 'variant' => null])
@if($href)
    <a href="{{ $disabled ? '#' : $href }}" title="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->class(['app-icon-button', 'app-icon-button--'.$variant => $variant]) }} @if($disabled) aria-disabled="true" @endif><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></a>
@else
    <button type="{{ $type }}" title="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->class(['app-icon-button', 'app-icon-button--'.$variant => $variant]) }} @disabled($disabled)><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></button>
@endif
