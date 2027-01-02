{{-- Le tableau de bord de l'Admin Sago. --}}
@extends('layouts.portal')
@section('title','Tableau de bord · PharmaCare')
@section('page-title','Tableau de bord')
@section('hide-breadcrumb','1')
@section('content')
<style>.sd-backup{display:flex;flex-wrap:wrap;gap:12px 40px;margin:0;padding:15px}.sd-backup dt{font-size:13px;color:var(--pc-color-text-muted)}.sd-backup dd{margin:2px 0 0;font-weight:700;color:var(--pc-color-text)}.sd-backup-alert,.sd-backup-good{margin:0;padding:0 15px 15px;font-weight:600}.sd-backup-alert{color:var(--pc-status-danger-text)}.sd-backup-good{color:var(--pc-status-success-text)}</style>
<main class="sd-page">
 <header class="sd-head"><h1>Bienvenue, {{ auth()->user()->first_name ?: auth()->user()->name }}</h1><p>Vue d’ensemble globale de la plateforme PharmaCare.</p></header>
 <section class="pc-kpi-grid pc-kpi-grid--five" aria-label="Indicateurs des organisations">
 @foreach([
  ['domain',$sagoStats['organizations_total'],'Organisations enregistrées','blue',route('configuration.organization')],
  ['verified_user',$sagoStats['active'],'Organisations actives','green',route('configuration.organization',['status'=>'active'])],
  ['public',$sagoStats['single'],'Organisations unipays','purple',route('configuration.organization',['access'=>'single_country'])],
  ['language',$sagoStats['multi'],'Organisations multipays','orange',route('configuration.organization',['access'=>'multi_country'])],
  ['shield',$sagoStats['organizations_total'] ? $sagoStats['compliance'].' %' : '—','Configurations synchronisées','navy',route('configuration.platform-standards.index')]
 ] as [$icon,$value,$label,$tone,$url])
  <x-app-kpi-card :label="$label" :value="$value" :icon="$icon" :href="$url" />
 @endforeach
 </section>
 {{-- Les sauvegardes : la date de la dernière bonne copie, et les alertes en rouge. --}}
 <section class="sd-card" id="sauvegardes"><header><h2>Sauvegardes</h2></header>
  @php($backupDate = fn ($date) => $date ? $date->setTimezone(\App\Support\LocalTime::zone())->format('d/m/Y H:i') : '—')
  <dl class="sd-backup"><div><dt>Dernière bonne copie</dt><dd>{{ $backupDate($backups['last']) }}</dd></div><div><dt>Copie 2 (OneDrive)</dt><dd>{{ $backupDate($backups['second']) }}</dd></div></dl>
  @forelse($backups['alerts'] as $alert)<p class="sd-backup-alert" role="alert">{{ $alert }}</p>@empty<p class="sd-backup-good">Les sauvegardes sont à jour.</p>@endforelse
 </section>
 <div>
  <section class="sd-card"><header><h2>Gestion de la plateforme</h2></header><div class="sd-action-list">
   <a href="{{ route('configuration.organization') }}"><span class="material-symbols-outlined">domain</span><span><strong>Organisations</strong><small>Consulter et gérer les organisations autorisées.</small></span><span class="material-symbols-outlined">arrow_forward</span></a>
   <a href="{{ route('configuration.platform-standards.index') }}"><span class="material-symbols-outlined">tune</span><span><strong>Standards et référentiels</strong><small>Accéder aux paramètres de plateforme autorisés.</small></span><span class="material-symbols-outlined">arrow_forward</span></a>
   <a href="{{ route('profile.show') }}"><span class="material-symbols-outlined">person</span><span><strong>Mon profil</strong><small>Gérer vos informations personnelles et votre mot de passe.</small></span><span class="material-symbols-outlined">arrow_forward</span></a>
  </div></section>
 </div>
</main>
@endsection
