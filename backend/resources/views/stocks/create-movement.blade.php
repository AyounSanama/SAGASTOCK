{{-- Le formulaire d'une entrée ou d'une sortie. --}}
@extends('layouts.portal')
@section('title')
Nouveau mouvement de stock · PharmaCare
@endsection
@section('page-title')
Nouveau mouvement
@endsection
{{-- Les styles de la page restent rangés sous « movement-page ». --}}
@push('styles')<style>.movement-page{&{--o:var(--pc-color-primary-strong);--od:var(--pc-color-primary-strong);--ink:var(--pc-color-text);--muted:var(--pc-color-text-muted);--line:var(--pc-color-border);--soft:var(--pc-color-background);--red:var(--pc-status-danger-text);--green:var(--pc-status-success-text)}*{box-sizing:border-box}.page-head h1{margin:0 0 7px}.page-head p{margin:0 0 24px;color:var(--muted)}.notice{display:flex;gap:12px;background:var(--pc-color-background);border:1px solid var(--pc-color-border);padding:15px;border-radius:12px;margin-bottom:18px}.notice strong{display:block;margin-bottom:3px}.card{background:var(--pc-color-surface);border:1px solid var(--line);border-radius:18px;padding:26px;box-shadow:0 12px 34px #3923150b}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.wide{grid-column:1/-1}label{display:block;font-size:14px;font-weight:750;margin-bottom:6px}input,select,textarea{width:100%;padding:12px;border:1px solid var(--pc-color-text-muted);border-radius:10px;background:var(--pc-color-surface);font:inherit}input:focus,select:focus,textarea:focus{outline:3px solid #f47a2022;border-color:var(--o)}textarea{min-height:100px;resize:vertical}.hint{display:block;color:var(--muted);font-size:12px;margin-top:5px}.actions{display:flex;justify-content:flex-end;gap:10px;margin-top:26px;padding-top:20px;border-top:1px solid var(--line)}button,.button{border:0;border-radius:10px;padding:11px 17px;font-weight:800;text-decoration:none;cursor:pointer}.primary{background:var(--o);color:#fff}.secondary{background:var(--pc-color-surface);border:1px solid var(--line);color:var(--ink)}.errors{background:var(--pc-status-danger-bg);color:var(--red);padding:14px 18px;border-radius:11px;margin-bottom:18px}@media(max-width:650px){.grid{grid-template-columns:1fr}.actions{flex-direction:column-reverse}.actions>*{width:100%;text-align:center}}}</style>@endpush
@section('content')
<div class="movement-page">
<x-app-page-header title="Enregistrer un mouvement de stock" description="Choisissez le site, le médicament et le lot concernés."><x-slot:actions><a class="button secondary" href="{{ route('organizations.stocks.index',$organization) }}">Retour au stock</a></x-slot:actions></x-app-page-header>
<div class="notice"><span>ⓘ</span><div><strong>Registre pharmaceutique immuable</strong>Un mouvement validé ne peut être ni modifié ni supprimé. Toute erreur est corrigée par un mouvement compensatoire traçable.</div></div>
@if($errors->any())<div class="errors" role="alert"><strong>Le mouvement n’a pas été enregistré :</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="card" method="post" action="{{ route('organizations.stocks.movements.store',$organization) }}">@csrf
<div class="grid">
<div><label for="site_id">Site de stockage / dispensation *</label><select id="site_id" name="site_id" required><option value="">Sélectionner un site</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(old('site_id')===$site->id)>{{ $site->name }} · {{ $site->healthFacility->name }}</option>@endforeach</select></div>
<div><label for="movement_type">Nature du mouvement *</label><select id="movement_type" name="movement_type" required><option value="">Sélectionner une opération</option>@foreach($movementLabels as $value=>$label)<option value="{{ $value }}" @selected(old('movement_type')===$value)>{{ $label }}</option>@endforeach</select></div>@include('stocks.partials.movement-fields', ['products' => $products, 'prefix' => 'page'])

<div><label for="quantity">Quantité *</label><input id="quantity" type="number" name="quantity" value="{{ old('quantity') }}" min="0.0001" step="0.0001" inputmode="decimal" required></div>
<div class="wide"><label for="reason">Justification <span id="required-mark"></span></label><textarea id="reason" name="reason" placeholder="Décrivez le motif, la pièce justificative ou les circonstances du mouvement">{{ old('reason') }}</textarea><small class="hint">Obligatoire pour les ajustements, pertes, détériorations, péremptions, quarantaines et destructions.</small></div>
</div>
<div class="actions"><a class="button secondary" href="{{ route('organizations.stocks.index',$organization) }}">Annuler</a><button class="primary success" type="submit">Valider le mouvement</button></div>
</form>
</div>
<script nonce="{{ Vite::cspNonce() }}">
function updateReason(type){const required=['adjustment_in','adjustment_out','loss','damage','expiry','quarantine','destruction'].includes(type);document.getElementById('reason').required=required;document.getElementById('required-mark').textContent=required?'*':''}document.getElementById('movement_type').addEventListener('change',event=>updateReason(event.target.value));updateReason(document.getElementById('movement_type').value);
</script>
@endsection
