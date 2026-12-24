{{-- LE JOURNAL D'AUDIT : qui a fait quoi, les activités suspectes et les comptes bloqués. Le journal ne se modifie jamais. --}}
@extends('layouts.portal')
@section('title', 'Journal d’audit · PharmaCare')
@section('page-title', __('Journal d’audit'))
@section('content')
<div class="settings-page" style="max-width:none">
    <x-app-page-header title="Journal d’audit" description="Qui a fait quoi, et quand. Aucune information de santé n’y figure." />

    @if(session('status'))<p class="settings-card" role="status">{{ session('status') }}</p>@endif
    <nav class="audit-tabs" aria-label="Journal d’audit">
        <a href="{{ route('sago.audit') }}" @if($tab === 'all') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">history</span><span>Toutes les actions</span></a>
        <a href="{{ route('sago.audit', ['tab' => 'suspicious']) }}" @if($tab === 'suspicious') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">gpp_maybe</span><span>Activités suspectes</span> <span class="app-badge app-badge--{{ $alerts->isEmpty() ? 'neutral' : 'danger' }}">{{ $alerts->count() }}</span></a>
        <a href="{{ route('sago.audit', ['tab' => 'blocked']) }}" @if($tab === 'blocked') aria-current="page" @endif><span class="material-symbols-outlined" aria-hidden="true">lock</span><span>Comptes bloqués ou désactivés</span> <span class="app-badge app-badge--{{ $blocked->isEmpty() ? 'neutral' : 'danger' }}">{{ $blocked->count() }}</span></a>
    </nav>

    @if($tab === 'suspicious')
        <section class="settings-card"><header><span class="material-symbols-outlined" aria-hidden="true">gpp_maybe</span><div><h2>Activités suspectes</h2><p>Les connexions anormales des 7 derniers jours.</p></div></header>@include('accounts.alerts')</section>
    @endif
    @if($tab === 'blocked')
        <section class="settings-card"><header><span class="material-symbols-outlined" aria-hidden="true">lock</span><div><h2>Comptes bloqués ou désactivés</h2><p>Vous débloquez les comptes Coordination. La Coordination débloque les comptes de son équipe et de ses FOSA.</p></div></header>@include('accounts.blocked')</section>
    @else

    {{-- Les filtres : la personne, le type d'action et les dates. --}}
    <form class="settings-card audit-filters" method="get" action="{{ route('sago.audit') }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-app-input data-suggest="users" name="search" label="Personne" icon="search" :value="$filters['search'] ?? ''" placeholder="Nom ou adresse e-mail" />
        <label class="app-field" for="family"><span class="app-field__label">Type d’action</span>
            <span class="app-field__control"><select class="app-field__input" id="family" name="family"><option value="">Tout</option>@foreach($families as $key => $label)<option value="{{ $key }}" @selected(($filters['family'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></span>
        </label>
        <x-app-input name="from" type="date" label="Du" :value="$filters['from'] ?? ''" />
        <x-app-input name="to" type="date" label="Au" :value="$filters['to'] ?? ''" />
        <div class="settings-row"><x-app-button type="submit" icon="filter_alt">Filtrer</x-app-button>@if(array_filter($filters))<x-app-button :href="route('sago.audit', ['tab' => $tab])" variant="secondary">Effacer</x-app-button>@endif</div>
    </form>

    <section class="settings-card">
        <p class="settings-help" style="margin-bottom:12px"><span>{{ $logs->total() }}</span> <span>action(s) trouvée(s)</span></p>
        @if($logs->isEmpty())
            <x-app-empty-state title="Aucune action trouvée" description="Changez les filtres pour voir d’autres lignes." icon="history" />
        @else
        <div class="table-wrap"><table class="audit-table">
            <thead><tr><th>Date</th><th>Personne</th><th>Action</th><th>Détails</th><th>Adresse IP</th><th>Actions</th></tr></thead>
            <tbody>
            @foreach($logs as $log)
                <tr>
                    <td style="white-space:nowrap">{{ $log->created_at->local()->format('d/m/Y H:i:s') }}</td>
                    <td><strong>{{ $log->user?->name ?? 'Système' }}</strong>@if($log->user)<small>{{ $log->user->email }}</small>@endif</td>
                    <td><span class="app-badge {{ $trail->isSensitive($log->event) ? 'app-badge--danger' : 'app-badge--info' }}">{{ $trail->label($log->event) }}</span></td>
                    <td>
                        {{-- Avant et après, seulement si quelque chose a changé. Les secrets sont déjà masqués. --}}
                        @php($fields = array_unique([...array_keys($log->old_values ?? []), ...array_keys($log->new_values ?? [])]))
                        @if($fields)
                            <details class="audit-changes"><summary>Voir</summary><dl data-no-i18n>
                                @foreach($fields as $field)
                                    @php($before = $log->old_values[$field] ?? null)
                                    @php($after = $log->new_values[$field] ?? null)
                                    <div><dt>{{ $field }}</dt><dd>@if($log->old_values){{ is_scalar($before) || $before === null ? ($before ?? '—') : json_encode($before, JSON_UNESCAPED_UNICODE) }} → @endif{{ is_scalar($after) || $after === null ? ($after ?? '—') : json_encode($after, JSON_UNESCAPED_UNICODE) }}</dd></div>
                                @endforeach
                            </dl></details>
                        @else<span aria-hidden="true">—</span>@endif
                    </td>
                    <td>{{ $log->ip_address ?? '—' }}</td>
                    <td>@if($log->user)<x-app-action-menu>@include('accounts.actions', ['account' => $log->user])</x-app-action-menu>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-app-pagination :paginator="$logs" />
        @endif
    </section>
    @endif
</div>
@endsection
