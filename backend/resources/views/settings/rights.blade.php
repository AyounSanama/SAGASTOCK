{{-- LES DROITS : le chef choisit un endroit, puis active ou désactive chaque droit du niveau juste en dessous. --}}
<section class="settings-card" id="droits">
    <header><span class="material-symbols-outlined" aria-hidden="true">key</span><div><h2>{{ $rights['title'] }}</h2><p>{{ $rights['help'] }}</p></div></header>
    {{-- La page revient ici après un clic : le message s'affiche donc ici, pas tout en haut. --}}
    @if(session('rights_status'))<div class="settings-alert" role="status" style="margin-bottom:14px"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span>{{ session('rights_status') }}</span></div>@endif
    @if($rights['places']->isEmpty())
        <p class="settings-help">{{ $rights['empty'] }}</p>
    @else
    <form class="settings-row" method="get" action="{{ route('settings.show') }}#droits">
        <label class="app-field" for="rights-place"><span class="app-field__label">{{ $rights['choice'] }}</span>
            <span class="app-field__control"><select class="app-field__input" id="rights-place" name="droits_pour" data-auto-submit><option value="">Choisir…</option>@foreach($rights['places'] as $id => $name)<option value="{{ $id }}" @selected($rights['selected'] === (string) $id)>{{ $name }}</option>@endforeach</select></span>
        </label>
        <noscript><x-app-button type="submit">Afficher</x-app-button></noscript>
    </form>
    @if($rights['selected'])
        <ul class="rights-list">
            @foreach($rights['buttons'] as $button)
                <li>
                    <div><strong>{{ $button['label'] }}</strong>
                        <small><span>{{ $button['on'] ? 'Activé' : 'Désactivé' }}</span>@if($button['changed_at']) · {{ $button['changed_at']->local()->format('d/m/Y H:i') }}@if($button['changed_by']) · <span data-no-i18n>{{ $button['changed_by'] }}</span>@endif @endif</small>
                        @if($button['blocked'])<small class="rights-blocked"><span>{{ \App\Services\DelegatedRightsService::SITE_CUT_MESSAGE }}</span></small>@endif</div>
                    {{-- Éteindre demande une confirmation : les comptes de cet endroit perdent ce droit tout de suite. --}}
                    <form method="post" action="{{ route($rights['route'], [$rights['selected'], $button['key']]) }}" @if($button['on']) data-confirm="Désactiver « {{ $button['label'] }} » pour {{ $rights['places'][$rights['selected']] }} ? {{ $rights['type'] === 'user' ? 'Cette personne perd ce droit tout de suite.' : 'Tous ses comptes perdent ce droit tout de suite.' }}{{ $button['warning'] ? ' '.$button['warning'] : '' }}" @endif>
                        @csrf @method('PUT')
                        <input type="hidden" name="enabled" value="{{ $button['on'] ? 0 : 1 }}">
                        <button class="rights-btn-switch" type="submit" role="switch" @disabled($button['blocked']) aria-checked="{{ $button['on'] ? 'true' : 'false' }}" aria-label="{{ $button['label'] }}" title="{{ $button['blocked'] ? 'Désactivé pour toute la FOSA' : ($button['on'] ? 'Désactiver' : 'Activer') }}"><span aria-hidden="true"></span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    @endif
</section>
@push('styles')<style>
.rights-list{display:grid;margin:16px 0 0;padding:0;list-style:none}
.rights-list li{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-top:1px solid var(--pc-color-border)}
.rights-list li>div{min-width:0}.rights-list strong{display:block;font-size:14px}.rights-list small{color:var(--pc-color-text-muted);font-size:12.5px}.rights-list form{margin:0}
/* « btn- » dans le nom : le style général des boutons ne le recolore pas. */
body.pc-app button.rights-btn-switch,button.rights-btn-switch{position:relative;display:block!important;flex:none;width:52px!important;min-width:52px!important;height:30px!important;min-height:30px!important;padding:0!important;border:1px solid var(--pc-color-control-border)!important;border-radius:99px!important;background:var(--pc-status-neutral-bg)!important;box-shadow:none!important;cursor:pointer}
.rights-btn-switch span{position:absolute;top:3px;left:3px;width:22px;height:22px;border-radius:50%;background:var(--pc-color-text-muted);transition:transform .15s}
body.pc-app button.rights-btn-switch[aria-checked=true],button.rights-btn-switch[aria-checked=true]{background:var(--pc-color-primary-strong)!important;border-color:var(--pc-color-primary-strong)!important}
.rights-btn-switch[aria-checked=true] span{transform:translateX(22px);background:#FFFFFF}
body.pc-app button.rights-btn-switch:disabled,button.rights-btn-switch:disabled{cursor:not-allowed;opacity:.5}
.rights-blocked{display:block}
.rights-btn-switch:focus-visible{outline:3px solid var(--pc-color-primary);outline-offset:2px}
</style>@endpush
