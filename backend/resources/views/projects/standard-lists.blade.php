{{-- Les Listes Standard : une ligne par projet. --}}
@extends('layouts.portal')
@section('title', 'Listes standard · PharmaCare')
@section('page-title', 'Listes standard')
@section('content')
<x-app-page-header title="Listes standard" description="Une liste par projet : les produits que ses FOSA peuvent utiliser."><x-slot:actions>@if(config('pharmacare_v1.features.kits') && auth()->user()->hasPermission('kits.manage'))<x-app-button :href="route('modules.kits')" variant="secondary" icon="deployed_code">Kits</x-app-button>@endif</x-slot:actions></x-app-page-header>
<x-app-card>
@if($projects->isEmpty())
 <x-app-empty-state icon="format_list_bulleted" title="Aucun projet" description="Une liste standard appartient toujours à un projet." />
@else
 <div style="overflow-x:auto"><table class="list-table"><thead><tr><th>Projet</th><th>État</th><th>Produits</th><th></th></tr></thead><tbody>
 @foreach($projects as $project)
  {{-- On montre la version en vigueur ; sinon la dernière préparée. --}}
  @php($versions = $lists->get($project->id)?->versions)
  @php($version = $versions?->firstWhere('status', 'published') ?? $versions?->first())
  <tr><td><strong>{{ $project->name }}</strong><small>{{ $project->code }}</small></td>
  <td><x-app-badge :variant="match($version?->status) { 'published' => 'success', 'draft' => 'info', default => 'neutral' }">{{ match($version?->status) { 'published' => 'Publiée', 'draft' => 'Brouillon', default => 'À préparer' } }}</x-app-badge></td>
  <td>{{ $version?->products_count ?? 0 }}</td>
  <td style="text-align:right"><a class="app-button app-button--secondary" href="{{ route('projects.standard-list.show', $project) }}">Ouvrir</a></td></tr>
 @endforeach
 </tbody></table></div>
@endif
</x-app-card>
@endsection
@push('styles')<style>.list-table{width:100%;border-collapse:collapse}.list-table th,.list-table td{padding:13px 12px;text-align:left;border-bottom:1px solid var(--pc-color-border)}.list-table th{font-size:12px;color:var(--pc-color-text-muted)}.list-table small{display:block;color:var(--pc-color-text-muted)}</style>@endpush
