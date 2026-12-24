{{-- LE MENU À TROIS POINTS : on clique, et les actions possibles s'affichent. Sans action possible, le bouton disparaît (voir design-system.css). --}}
@props(['label' => 'Actions'])
@php($menuId = 'menu-'.\Illuminate\Support\Str::random(10))
<div {{ $attributes->class('app-action-menu') }}>
    <button type="button" class="app-icon-button app-action-menu__trigger" popovertarget="{{ $menuId }}" title="{{ $label }}" aria-label="{{ $label }}"><span class="material-symbols-outlined" aria-hidden="true">more_vert</span></button>
    <div id="{{ $menuId }}" class="app-action-menu__panel" popover data-action-menu role="group" aria-label="{{ $label }}">{{ $slot }}</div>
</div>
