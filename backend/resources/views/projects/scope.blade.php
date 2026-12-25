{{-- La page « Configuration des projets ». --}}
@extends('layouts.portal')
@section('title', ($projectMode ? 'Mon projet' : 'Configuration des projets').' · PharmaCare')
@section('page-title', $projectMode ? 'Mon projet' : 'Configuration des projets')
@section('content')
<x-app-page-header :title="$projectMode ? 'Mon projet' : 'Configuration des projets'" :description="$projectMode ? 'Consultez les informations et paramètres autorisés du projet qui vous est affecté.' : 'Gérez les projets de votre coordination, leurs responsables, leurs bailleurs et leur configuration.'">
 <x-slot:actions>@if($projectAdminRole && $accountProjects->isNotEmpty())<x-app-button type="button" variant="secondary" icon="person_add" data-admin-for="" data-sheet-open="project-admin-sheet">Créer un Admin Projet</x-app-button>@endif @if($canCreateProject)<x-app-button type="button" icon="add" data-sheet-open="project-create-sheet">Créer un projet</x-app-button>@endif</x-slot:actions>
</x-app-page-header>
@if($projectMode)@include('projects.partials.project-admin-tabs', ['activeTab' => 'project'])@endif
@unless($projectMode)
 @include('projects.partials.configuration-tabs', ['activeTab' => 'projects'])
@endunless
@if(session('status'))<div class="project-alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="project-alert error"><strong>Le formulaire contient des erreurs.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="app-kpi-grid">
 <x-app-kpi-card label="Total projets" :value="$projects->count()" icon="account_tree" caption="Dans votre coordination" tone="blue" />
 <x-app-kpi-card label="Projets actifs" :value="$projects->where('is_active', true)->count()" icon="verified" caption="Actuellement actifs" tone="green" />
 <x-app-kpi-card label="Bailleurs associés" :value="$projects->flatMap->donors->unique('id')->count()" icon="handshake" caption="Financements" tone="orange" />
 <x-app-kpi-card label="Projets archivés" :value="$archivedProjects->count()" icon="archive" caption="Historique conservé" tone="purple" />
</section>
<x-app-card class="project-workspace">
 <x-app-filter-bar :action="route('modules.projects')">
  <x-app-search-input data-suggest="projects" name="search" :value="request('search')" placeholder="Rechercher par nom ou code…" />
  <select class="project-select" name="status"><option value="">Tous les statuts</option><option value="active" @selected(request('status')==='active')>Actifs</option><option value="inactive" @selected(request('status')==='inactive')>Inactifs</option></select>
  <x-slot:actions><x-app-button type="submit" variant="secondary" icon="filter_alt">Filtrer</x-app-button>@if(request('search') || request('status'))<a class="app-button app-button--ghost" href="{{ route('modules.projects') }}">Réinitialiser</a>@endif</x-slot:actions>
 </x-app-filter-bar>
 @if($projects->isEmpty())
  <x-app-empty-state icon="account_tree" title="Aucun projet" description="Créez le premier projet de votre coordination avec son responsable et ses financements." />
 @else
 {{-- La coordination n'est écrite que s'il y en a plusieurs. --}}
 @php($severalMissions = $projects->pluck('mission_id')->unique()->count() > 1)
 <div class="project-table-wrap"><table class="project-table"><thead><tr><th>Projet</th>@if($severalMissions)<th>Coordination</th>@endif<th>Bailleurs & programme</th><th>Admin Projet</th><th>Période</th><th>Statut</th><th>Actions</th></tr></thead><tbody>
 @foreach($projects as $project)<tr>
  <td><strong>{{ $project->name }}</strong><small>{{ $project->code }}@if($project->implementing_partner) · {{ $project->implementing_partner }}@endif</small>@if($project->responsible_name)<small>Responsable : {{ $project->responsible_name }}</small>@endif</td>
  @if($severalMissions)<td>{{ $project->mission->name }}</td>@endif
  <td>{{ $project->donors->pluck('name')->join(', ') ?: 'Aucun bailleur' }}<small>{{ $project->programs->pluck('name')->join(', ') ?: 'Aucun programme' }}</small><small>Périodicité de commande : {{ $project->order_period_months ? $project->order_period_months.' mois' : '—' }} · Délai : {{ $project->delivery_lead_time_months ? $project->delivery_lead_time_months.' mois' : '—' }} · Sécurité : {{ $project->safety_stock_months ? str_replace('.', ',', (string) (float) $project->safety_stock_months).' mois' : '—' }}</small></td>
  <td>@forelse($project->administrators as $administrator)<div>{{ $administrator->name }}<small>{{ $administrator->email }}</small></div>@empty<div>Non affecté</div>@if($projectAdminRole)<x-app-button type="button" variant="secondary" icon="person_add" class="project-admin-add" data-admin-for="{{ $project->id }}" data-sheet-open="project-admin-sheet">Créer un Admin Projet</x-app-button>@endif @endforelse</td>
  <td>{{ $project->starts_on?->format('d/m/Y') ?? '—' }}<small>au {{ $project->ends_on?->format('d/m/Y') ?? '—' }}</small></td>
  <td><x-app-badge :variant="match($project->status) { 'active' => 'success', 'closed' => 'neutral', default => 'warning' }">{{ $project->status_label }}</x-app-badge></td>
  <td><x-app-action-menu>@if($projectAdminRole)<button type="button" class="app-icon-button" title="Créer un Admin Projet" data-admin-for="{{ $project->id }}" data-sheet-open="project-admin-sheet"><span class="material-symbols-outlined">person_add</span></button>@endif{{-- Ce bouton ouvre les bailleurs : on le montre seulement à ceux qui ont le droit. --}}@if(auth()->user()->hasPermission('funding.view'))<a class="app-icon-button" title="Voir et configurer" href="{{ route('organizations.projects.funding.index', [$project->organization_id, $project]) }}"><span class="material-symbols-outlined">visibility</span></a>@endif<a class="app-icon-button" title="Configuration médicale" href="{{ route('projects.medical-configuration', $project) }}"><span class="material-symbols-outlined">medical_services</span></a>@if(auth()->user()->hasPermission('projects.manage'))<button type="button" class="app-icon-button" title="Modifier" data-dialog-open="edit-project-{{ $project->id }}"><span class="material-symbols-outlined">edit</span></button><form method="post" action="{{ route('organizations.projects.destroy', [$project->organization_id, $project]) }}" data-confirm="Archiver ce projet ? Son historique sera conservé.">@csrf @method('DELETE')<button class="app-icon-button danger" title="Archiver"><span class="material-symbols-outlined">archive</span></button></form>@endif</x-app-action-menu></td>
 </tr>@endforeach
 </tbody></table></div>
 @endif
</x-app-card>
@if(auth()->user()->hasPermission('projects.manage'))
@foreach($projects as $project)<x-form-sheet id="edit-project-{{ $project->id }}" title="Modifier le projet"><form class="project-form" method="post" action="{{ route('organizations.projects.update', [$project->organization_id, $project]) }}">@csrf @method('PUT')<input type="hidden" name="form_context" value="edit-project-{{ $project->id }}">@include('projects.partials.form-errors', ['sheet' => 'edit-project-'.$project->id])<div class="form-grid"><input type="hidden" name="mission_id" value="{{ $project->mission_id }}"><label>Code *<input name="code" value="{{ $project->code }}" required></label><label>Nom *<input name="name" value="{{ $project->name }}" required></label>@include('projects.partials.identity-fields', ['project' => $project])<label>Date de début<input type="date" name="starts_on" value="{{ $project->starts_on?->format('Y-m-d') }}"></label><label>Date de fin<input type="date" name="ends_on" value="{{ $project->ends_on?->format('Y-m-d') }}"></label>@include('projects.partials.funding-fields', ['project' => $project])<label>Périodicité de commande<select name="order_period_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected($project->order_period_months==$month)>{{ $month }} mois</option>@endforeach</select></label><label>Délai de livraison<select name="delivery_lead_time_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected($project->delivery_lead_time_months==$month)>{{ $month }} mois</option>@endforeach</select></label><label>Stock de sécurité<select name="safety_stock_months"><option value="">Non renseigné</option>@foreach(\App\Models\HealthFacility::SAFETY_STOCK_OPTIONS as $months){{-- Décision D-06 : 0,25 à 2 mois --}}<option value="{{ $months }}" @selected((string) (float) ($project->safety_stock_months ?? '') === (string) (float) $months)>{{ str_replace('.', ',', (string) $months) }} mois</option>@endforeach</select></label><label class="wide">Description<textarea name="description" rows="3">{{ $project->description }}</textarea></label></div><div class="form-sheet-actions"><x-app-button type="button" variant="danger-outline" data-sheet-close="edit-project-{{ $project->id }}">Annuler</x-app-button><x-app-button type="submit" icon="save">Enregistrer</x-app-button></div></form></x-form-sheet>@endforeach
@endif
@if($archivedProjects->isNotEmpty())<details class="project-archives"><summary>Projets archivés ({{ $archivedProjects->count() }})</summary>@foreach($archivedProjects as $project)<div><span><strong>{{ $project->name }}</strong> · {{ $project->code }}</span><form method="post" action="{{ route('organizations.projects.restore', [$project->organization_id, $project->id]) }}" data-confirm="Restaurer ce projet ?">@csrf <x-app-button type="submit" variant="secondary" icon="restore">Restaurer</x-app-button></form></div>@endforeach</details>@endif

@if($projectAdminRole)
{{-- Crée le compte d'un Admin Projet et le rattache à un projet qui existe déjà. Même création sécurisée que partout (users.store). --}}
<x-form-sheet id="project-admin-sheet" title="Créer un Admin Projet" description="Le compte est rattaché au projet choisi. La personne changera son mot de passe à sa première connexion.">
 <form method="post" action="{{ route('users.store') }}" class="project-form" data-project-admin-form data-single-submit>@csrf
  @include('projects.partials.form-errors', ['sheet' => 'project-admin-sheet'])<input type="hidden" name="form_context" value="project-admin-sheet"><input type="hidden" name="role_id" value="{{ $projectAdminRole->id }}"><input type="hidden" name="is_active" value="1">
  <input type="hidden" name="organization_id" value="{{ old('organization_id') }}"><input type="hidden" name="mission_id" value="{{ old('mission_id') }}">
  <div class="form-grid">
   <label class="wide">Projet *<select name="project_id" required><option value="">Sélectionner un projet</option>@foreach($accountProjects as $project)<option value="{{ $project->id }}" data-organization="{{ $project->organization_id }}" data-mission="{{ $project->mission_id }}" @selected(old('project_id') === $project->id)>{{ $project->name }} ({{ $project->code }})</option>@endforeach</select></label>
   <label>Prénom *<input name="first_name" value="{{ old('first_name') }}" required maxlength="80"></label><label>Nom *<input name="last_name" value="{{ old('last_name') }}" required maxlength="80"></label>
   <label>E-mail *<input type="email" name="email" value="{{ old('email') }}" required></label><label>Identifiant *<input name="username" value="{{ old('username') }}" required></label>
   <label>Téléphone<input type="tel" name="phone" value="{{ old('phone') }}" maxlength="40"><small>Sans indicatif, celui du pays est ajouté.</small></label><label>Adresse<input name="address" value="{{ old('address') }}" maxlength="255"></label>
   <label>Mot de passe *<input type="password" name="password" autocomplete="new-password" required><small>8 caractères au moins : majuscule, minuscule, chiffre et signe.</small></label><label>Confirmation *<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
  </div>
  <div class="form-sheet-actions"><x-app-button type="button" variant="secondary" data-sheet-close="project-admin-sheet">Annuler</x-app-button><x-app-button type="submit" icon="person_add">Créer le compte</x-app-button></div>
 </form>
</x-form-sheet>
{{-- Le bouton d'une ligne choisit déjà son projet ; l'organisation et la coordination suivent le projet choisi. --}}
<script nonce="{{ Vite::cspNonce() }}">document.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('[data-project-admin-form]'), project=form.elements.project_id;
 const sync=()=>{const chosen=project.selectedOptions[0]?.dataset ?? {};form.elements.organization_id.value=chosen.organization ?? '';form.elements.mission_id.value=chosen.mission ?? ''};
 project.addEventListener('change',sync);sync();
 document.querySelectorAll('[data-admin-for]').forEach(button=>button.addEventListener('click',()=>{project.value=button.dataset.adminFor;sync();form.closest('dialog').dispatchEvent(new Event('sheet:filled'))}));
});</script>
@endif
@if($canCreateProject)
<x-form-sheet id="project-create-sheet" title="Créer un projet" description="Le projet (et, si renseigné, son premier Admin Projet) est créé dans une opération sécurisée.">
 <form method="post" action="{{ route('organizations.projects.store', $organization) }}" class="project-form">@csrf<input type="hidden" name="form_context" value="project-create-sheet">@include('projects.partials.form-errors', ['sheet' => 'project-create-sheet'])
  <section><h3>Informations générales</h3><div class="form-grid">
   <input type="hidden" name="mission_id" value="{{ $coordination->id }}">
   <label>Code projet *<input name="code" value="{{ old('code') }}" required maxlength="50"></label><label>Nom / titre du projet *<input name="name" value="{{ old('name') }}" required maxlength="180"></label>
   @include('projects.partials.identity-fields', ['project' => null])
   <label>Date de début<input type="date" name="starts_on" value="{{ old('starts_on') }}"></label><label>Date de fin<input type="date" name="ends_on" value="{{ old('ends_on') }}"></label>
   <label class="wide">Description<textarea name="description" rows="3">{{ old('description') }}</textarea></label>
  </div></section>
  <section><h3>Bailleurs et programme</h3><div class="form-grid">
   @include('projects.partials.funding-fields', ['project' => null])
  </div></section>
  <section><h3>Configuration de la Liste Standard</h3><p>Étape suivante, dès la création du projet : niveau de soins (avec « Ajouter un service »), populations cibles, pathologies par population, puis la Liste Standard sous forme de tableau où chaque produit est retenu ou non.</p></section>
  <section><h3>Paramètres d’approvisionnement</h3><p>Obligatoires pour un projet au statut « Actif » ; chaque modification est historisée.</p><div class="form-grid">
   <label>Périodicité de commande<select name="order_period_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected(old('order_period_months')==$month)>{{ $month }} mois</option>@endforeach</select></label>
   <label>Délai de livraison<select name="delivery_lead_time_months"><option value="">Non renseigné</option>@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected(old('delivery_lead_time_months')==$month)>{{ $month }} mois</option>@endforeach</select></label>
   <label>Stock de sécurité<select name="safety_stock_months"><option value="">Non renseigné</option>@foreach(\App\Models\HealthFacility::SAFETY_STOCK_OPTIONS as $months){{-- Décision D-06 : 0,25 à 2 mois --}}<option value="{{ $months }}" @selected((string) (float) old('safety_stock_months', '') === (string) (float) $months)>{{ str_replace('.', ',', (string) $months) }} mois</option>@endforeach</select></label>
  </div></section>
  @if(auth()->user()->hasPermission('users.manage'))<section><h3>Premier Admin Projet <small>(facultatif)</small></h3><p>Vous pouvez créer maintenant le compte administrateur rattaché à ce projet, ou plus tard avec le bouton « Créer un Admin Projet » de la page des projets. Le rôle Admin Projet est automatique ; l’utilisateur devra changer son mot de passe à la première connexion.</p><div class="form-grid">
   <label>Prénom<input name="admin[first_name]" value="{{ old('admin.first_name') }}"></label><label>Nom<input name="admin[last_name]" value="{{ old('admin.last_name') }}"></label>
   <label>Email de connexion<input type="email" name="admin[email]" value="{{ old('admin.email') }}"></label><label>Téléphone<input name="admin[phone]" value="{{ old('admin.phone') }}"></label>
   <label>Identifiant<input name="admin[username]" value="{{ old('admin.username') }}"></label><label>Rôle<input value="Admin Projet" readonly></label>
   <label>Mot de passe<input type="password" name="admin[password]" autocomplete="new-password"></label><label>Confirmation<input type="password" name="admin[password_confirmation]" autocomplete="new-password"></label>
  </div></section>@endif
  <div class="form-sheet-actions"><x-app-button type="button" variant="secondary" data-sheet-close="project-create-sheet">Annuler</x-app-button><x-app-button type="submit" icon="add">Créer le projet</x-app-button></div>
 </form>
</x-form-sheet>
@endif
@endsection

@push('styles')<style>
.project-alert{margin:0 0 16px;padding:14px 16px;border-radius:12px;border:1px solid}.project-alert.success{background:var(--pc-status-success-bg);border-color:var(--pc-status-success-bg);color:var(--pc-status-success-text)}.project-alert.error{background:var(--pc-status-danger-bg);border-color:var(--pc-status-danger-bg);color:var(--pc-status-danger-text)}.project-workspace{margin-top:20px}.project-select,.project-form input,.project-form select,.project-form textarea,.project-edit-dialog input,.project-edit-dialog textarea{width:100%;min-height:46px;border:1px solid var(--pc-color-border);border-radius:12px;background:var(--pc-color-surface);padding:10px 12px;font:inherit;color:var(--pc-color-text)}.project-table-wrap{overflow-x:auto;margin-top:16px}.project-table{width:100%;border-collapse:collapse;min-width:1050px}.project-table th,.project-table td{padding:14px 12px;text-align:left;border-bottom:1px solid var(--pc-color-border);vertical-align:middle}.project-table th{font-size:12px;text-transform:uppercase;color:var(--pc-color-text-muted);background:var(--pc-color-background)}.project-table td{font-size:13px}.project-table small{display:block;margin-top:4px;color:var(--pc-color-text-muted)}.project-actions{display:flex;gap:6px}.project-actions form{margin:0}.project-actions .danger{color:var(--pc-status-danger-text)}.project-archives{margin-top:18px;padding:16px;border:1px solid var(--pc-color-border);border-radius:14px;background:var(--pc-color-surface)}.project-archives summary{font-weight:800;cursor:pointer}.project-archives>div{display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-top:1px solid var(--pc-color-border)}.project-sheet[hidden]{display:none}.project-sheet{position:fixed;inset:0;z-index:1000;display:flex;justify-content:flex-end}.project-sheet .backdrop{position:absolute;inset:0;border:0;background:rgba(15,30,55,.42)}.project-sheet .panel{position:relative;width:min(720px,100%);height:100%;overflow:auto;background:var(--pc-color-background);box-shadow:-20px 0 50px rgba(20,40,70,.18)}.project-sheet .panel>header{position:sticky;top:0;z-index:2;display:flex;justify-content:space-between;gap:16px;padding:24px;background:var(--pc-color-surface);border-bottom:1px solid var(--pc-color-border)}.project-sheet h2{margin:4px 0;font-size:24px}.project-sheet p{margin:0;color:var(--pc-color-text-muted)}.eyebrow{color:var(--pc-color-primary-text);font-size:12px;font-weight:800;text-transform:uppercase}.project-form{padding:20px}.project-form section{padding:20px;margin-bottom:16px;border:1px solid var(--pc-color-border);border-radius:16px;background:var(--pc-color-surface)}.project-form h3{margin:0 0 16px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.project-form label,.project-edit-dialog label{font-size:12px;font-weight:700}.project-form label small{font-weight:400;color:var(--pc-color-text-muted)}.project-form input,.project-form select,.project-form textarea{display:block;margin-top:6px}.project-form input[readonly]{background:var(--pc-color-background);color:var(--pc-color-text-muted)}.form-grid .wide{grid-column:1/-1}.project-form footer{position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:10px;padding:16px 0;background:var(--pc-color-background)}.project-edit-dialog{width:min(620px,calc(100% - 24px));border:0;border-radius:18px;padding:0;box-shadow:0 24px 70px rgba(15,30,55,.24)}.project-edit-dialog::backdrop{background:rgba(15,30,55,.45)}.project-edit-dialog form{padding:22px}.project-edit-dialog header,.project-edit-dialog footer{display:flex;justify-content:space-between;align-items:center;gap:12px}.project-edit-dialog h2{margin:4px 0 18px}.project-edit-dialog footer{justify-content:flex-end;margin-top:20px}.project-edit-dialog .check{display:flex;align-items:center;gap:8px}.project-edit-dialog .check input{width:auto;min-height:auto}@media(max-width:700px){.form-grid{grid-template-columns:1fr}.form-grid .wide{grid-column:auto}.project-sheet .panel>header{padding:18px}.project-form{padding:12px}.project-form section{padding:16px}.project-form footer .app-button{flex:1}}
.funding-picker{min-width:0;margin:0;padding:12px;border:1px solid var(--pc-color-border);border-radius:12px}.funding-picker legend{padding:0 6px;font-size:12px;font-weight:800}.funding-picker label{display:flex;align-items:center;gap:10px;padding:9px;border-radius:9px;cursor:pointer}.funding-picker label:hover{background:var(--pc-color-primary-soft)}.funding-picker input{width:18px;min-height:18px;margin:0;accent-color:var(--pc-color-primary)}.funding-picker span{min-width:0}.funding-picker small{display:inline;margin-left:6px}.funding-picker p{margin:8px;color:var(--pc-color-text-muted)}
.project-edit-dialog select{width:100%;min-height:46px;border:1px solid var(--pc-color-border);border-radius:12px;background:var(--pc-color-surface);padding:10px 12px;font:inherit;color:var(--pc-color-text)}.project-edit-dialog input[readonly]{background:var(--pc-color-background);color:var(--pc-color-text-muted)}
.project-admin-add{margin-top:6px;white-space:nowrap}
.funding-options{max-height:220px;overflow-y:auto}
</style>@endpush
{{-- Ouvre « Créer un projet » si l'adresse contient ?create=1.
     Après une erreur, rouvre la fenêtre d'où venait l'envoi (création ou modification d'un projet). --}}
@push('scripts')
@include('projects.partials.funding-link')
<script nonce="{{ Vite::cspNonce() }}">document.addEventListener('DOMContentLoaded',()=>{const failed=@json($errors->any() ? old('form_context', 'project-create-sheet') : null);const id=failed || (new URLSearchParams(location.search).get('create')==='1' ? 'project-create-sheet' : null);const sheet=id ? document.getElementById(id) : null;if(sheet && !sheet.open)sheet.showModal()});</script>@endpush
