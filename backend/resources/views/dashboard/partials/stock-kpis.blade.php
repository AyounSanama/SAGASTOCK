{{--
    Les trois chiffres du stock, communs aux accueils Projet et Coordination.
    « $figures » : les chiffres. « $link » : l'adresse de la page « Analyses ».
    Un clic ouvre la liste qui correspond au chiffre.
--}}
<a class="cd-kpi" href="{{ $link('modules.analyses', ['status' => 'stockout']) }}">
    <small>Produits en rupture</small><strong class="{{ $figures['stockouts'] > 0 ? 'cd-alert' : '' }}">{{ $figures['stockouts'] }}</strong>
    @if($figures['waiting'] > 0)<span><span>Moyenne pas encore connue :</span> {{ $figures['waiting'] }}</span>@else<span>Produits remis, plus rien en stock</span>@endif
</a>
<a class="cd-kpi" href="{{ $link('modules.analyses', ['status' => 'low']) }}">
    <small>Produits en pré-rupture</small><strong class="{{ $figures['low'] > 0 ? 'cd-alert' : '' }}">{{ $figures['low'] }}</strong>
    @if($figures['waiting'] > 0)<span><span>Moyenne pas encore connue :</span> {{ $figures['waiting'] }}</span>
    @elseif($figures['unplanned'] > 0)<span><span>FOSA sans date de livraison :</span> {{ $figures['unplanned'] }}</span>
    @else<span>Le stock finira avant la livraison</span>@endif
</a>
<a class="cd-kpi" href="{{ $link('modules.analyses.expiries', ['status' => 'risk']) }}">
    <small>Lots à risque de péremption</small><strong class="{{ $figures['risk'] > 0 ? 'cd-alert' : '' }}">{{ $figures['risk'] }}</strong>
    <span><span>Périment dans les 90 jours :</span> {{ $figures['soon'] }}</span>
</a>
