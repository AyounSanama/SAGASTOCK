{{-- La fiche d'un compte. --}}
<!doctype html><html lang="{{ app()->getLocale() }}" translate="no" class="notranslate"><head><meta charset="utf-8"><x-no-browser-translation /><x-app-icon /><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $managedUser->name }} · PharmaCare</title>
<style>:root{--o:var(--pc-color-primary-strong);--s:var(--pc-color-primary-soft);--d:var(--pc-color-text)}*{box-sizing:border-box}body{margin:0;font-family:system-ui;background:var(--s);color:var(--d)}header{background:var(--o);padding:12px 6%;color:white;display:flex;align-items:center;gap:14px}header img{width:42px;height:42px;object-fit:cover;border-radius:50%;background:var(--pc-color-surface)}header a{color:white;margin-right:18px}main{max-width:900px;margin:30px auto;padding:0 20px}.card{background:var(--pc-color-surface);padding:24px;border-radius:16px;margin-bottom:20px;box-shadow:0 10px 30px #7a350015}.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:18px}.label{color:var(--pc-color-text-muted);font-size:13px}.value{font-weight:700}.badge{display:inline-block;padding:6px 10px;border-radius:999px;background:var(--pc-status-neutral-bg);color:var(--pc-status-neutral-text)}.active{background:var(--pc-status-success-bg);color:var(--pc-status-success-text)}.actions{display:flex;gap:10px;flex-wrap:wrap}.button,button{background:var(--o);color:white;border:0;padding:11px 15px;border-radius:9px;font-weight:700;text-decoration:none}.danger{background:var(--pc-status-danger-solid)}.role-scope-card h2{margin:0 0 18px}.role-summary{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:18px;border:1px solid var(--pc-color-border);border-radius:13px;background:var(--pc-color-surface-subtle)}.role-name{font-size:19px;font-weight:800}.role-status{padding:5px 10px;border-radius:999px;background:var(--pc-status-success-bg);color:var(--pc-status-success-text);font-size:12px;font-weight:800}.scope-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:14px}.scope-item{padding:14px;border:1px solid var(--pc-color-border);border-radius:12px;background:var(--pc-color-surface)}.scope-item .value{margin-top:5px}.permissions-heading{display:flex;align-items:end;justify-content:space-between;gap:12px;margin:24px 0 12px;padding-top:20px;border-top:1px solid var(--pc-color-border)}.permissions-heading h3{margin:0}.permission-total{color:var(--pc-color-text-muted);font-size:13px;font-weight:700}.permission-groups{display:grid;gap:9px}.permission-group{border:1px solid var(--pc-color-border);border-radius:12px;background:var(--pc-color-surface);overflow:hidden}.permission-group summary{display:flex;align-items:center;gap:12px;padding:14px 16px;cursor:pointer;list-style:none;font-weight:750}.permission-group summary::-webkit-details-marker{display:none}.permission-group summary::after{content:'›';margin-left:auto;color:var(--pc-color-text-muted);font-size:22px;line-height:1;transition:transform .18s ease}.permission-group[open] summary::after{transform:rotate(90deg)}.permission-count{display:inline-grid;place-items:center;min-width:28px;height:24px;padding:0 8px;border-radius:999px;background:var(--pc-color-primary-soft);color:var(--pc-color-primary-text);font-size:12px;font-weight:800}.permission-list{list-style:none;margin:0;padding:2px 16px 15px;border-top:1px solid var(--pc-color-border)}.permission-list li{display:flex;align-items:flex-start;gap:9px;padding:9px 0;color:var(--pc-color-text)}.permission-check{color:var(--pc-status-success-text);font-weight:900}.empty-role{margin:0;color:var(--pc-color-text-muted)}@media(max-width:700px){.grid,.scope-grid{grid-template-columns:1fr}.role-summary,.permissions-heading{align-items:flex-start}.role-summary{flex-direction:column}.permissions-heading{flex-direction:column}.permission-group summary{padding:13px}.card{padding:18px}}</style></head>
@section('page-title', 'Fiche utilisateur')
<body class="pc-app ">@include('components.app-sidebar')<main><x-back-link :href="route('users.index')">Comptes utilisateurs</x-back-link>
@if(session('success'))<p class="card">{{ session('success') }}</p>@endif
<section class="card"><h1>{{ $managedUser->name }}</h1><p><span class="badge {{ $managedUser->is_active ? 'active' : '' }}">{{ $managedUser->is_active ? 'Compte actif' : 'Compte désactivé' }}</span></p>
<div class="grid" style="margin-top:16px"><div><div class="label">Identifiant</div><div class="value">{{ $managedUser->username ? '@'.$managedUser->username : 'Non renseigné' }}</div></div><div><div class="label">Adresse e-mail</div><div class="value">{{ $managedUser->email }}</div></div><div><div class="label">Téléphone</div><div class="value">{{ $managedUser->phone ?: 'Non renseigné' }}</div></div><div><div class="label">Adresse</div><div class="value">{{ $managedUser->address ?: 'Non renseigné' }}</div></div><div><div class="label">Dernière connexion</div><div class="value">{{ $managedUser->last_login_at?->local()->format('d/m/Y H:i') ?: 'Jamais' }}</div></div><div><div class="label">Mot de passe modifié</div><div class="value">{{ $managedUser->password_changed_at?->local()->format('d/m/Y H:i') ?: 'Non renseigné' }}</div></div></div></section>
<section class="card role-scope-card">
<h2>Rôle et périmètre</h2>
@forelse($managedUser->roles as $role)
@php
    $scopeType = $role->pivot->scope_type ?: 'platform';
    $scopeId = $role->pivot->scope_id;
    $scopeEntity = match ($scopeType) {
        'organization' => $scopeId ? \App\Models\Organization::find($scopeId) : null,
        'mission' => $scopeId ? \App\Models\Mission::with(['organization:id,name','country:id,name'])->find($scopeId) : null,
        'project' => $scopeId ? \App\Models\Project::with('organization:id,name')->find($scopeId) : null,
        'facility' => $scopeId ? \App\Models\HealthFacility::with('organization:id,name')->find($scopeId) : null,
        'site' => $scopeId ? \App\Models\Site::with('organization:id,name')->find($scopeId) : null,
        default => null,
    };
    $scopeLabel = match ($scopeType) {
        'organization' => 'Organisation',
        'mission' => 'Coordination pays',
        'project' => 'Projet',
        'facility' => 'Formation sanitaire',
        'site' => 'Site de dispensation',
        default => 'Plateforme',
    };
    $scopeName = $scopeEntity?->name ?? ($scopeType === 'platform' ? 'Toute la plateforme' : 'Périmètre non disponible');
    $organizationName = $scopeType === 'organization'
        ? $scopeEntity?->name
        : ($scopeEntity?->organization?->name ?? $managedUser->organization?->name);
    $categoryDefinitions = [
        'Utilisateurs & accès' => ['users.', 'roles.', 'permissions.'],
        'Projets' => ['missions.', 'projects.', 'project.'],
        'Formations sanitaires & sites' => ['health_facilities.', 'dispensing_sites.', 'facilities.', 'sites.', 'structures.'],
        'Référentiels & produits' => ['standard_lists.', 'catalog.', 'products.', 'batches.', 'modules.'],
        'Stock & réceptions' => ['stocks.', 'receipts.', 'transfers.'],
        'Dispensation' => ['dispensing.', 'dispensations.'],
        'Patients & ordonnances' => ['patients.', 'prescriptions.'],
        'Inventaires & commandes' => ['inventories.', 'orders.'],
        'Rapports & suivi' => ['reports.', 'dashboard.', 'alerts.'],
        'Synchronisation' => ['synchronization.', 'sync.'],
        'Journal d’activité' => ['activity_logs.', 'audit.'],
    ];
    $groupedPermissions = collect($categoryDefinitions)->mapWithKeys(fn ($prefixes, $category) => [$category => collect()]);
    $otherPermissions = collect();
    // Les kits sont masqués : leur droit n'est pas montré non plus.
    $shownPermissions = $role->permissions->reject(fn ($permission) => $permission->code === 'kits.manage' && ! config('pharmacare_v1.features.kits'));
    foreach ($shownPermissions->sortBy('name') as $permission) {
        $category = collect($categoryDefinitions)->search(fn ($prefixes) => collect($prefixes)->contains(fn ($prefix) => str_starts_with($permission->code, $prefix)));
        if ($category === false) {
            $otherPermissions->push($permission);
        } else {
            $groupedPermissions[$category]->push($permission);
        }
    }
    $groupedPermissions = $groupedPermissions->filter->isNotEmpty();
    if ($otherPermissions->isNotEmpty()) {
        $groupedPermissions->put('Autres permissions', $otherPermissions);
    }
    $permissionTotal = $groupedPermissions->sum(fn ($permissions) => $permissions->count());
@endphp
<div class="role-summary">
    <div><div class="label">Rôle</div><div class="role-name">{{ $role->name }}</div></div>
    @if($role->is_active !== null)<span class="role-status">{{ $role->is_active ? 'Actif' : 'Inactif' }}</span>@endif
</div>
<div class="scope-grid">
    <div class="scope-item"><div class="label">{{ $scopeLabel }}</div><div class="value">{{ $scopeName }}</div></div>
    @if($organizationName)<div class="scope-item"><div class="label">Organisation</div><div class="value">{{ $organizationName }}</div></div>@endif
    <div class="scope-item"><div class="label">Périmètre</div><div class="value">{{ $scopeLabel }} uniquement</div></div>
</div>
<div class="permissions-heading"><div><h3>Permissions accordées</h3><div class="permission-total">{{ $permissionTotal }} {{ $permissionTotal > 1 ? 'permissions' : 'permission' }}</div></div></div>
<div class="permission-groups">
@forelse($groupedPermissions as $category => $permissions)
<details class="permission-group" @if($loop->first) open @endif>
    <summary><span>{{ $category }}</span><span class="permission-count">{{ $permissions->count() }}</span></summary>
    <ul class="permission-list">@foreach($permissions as $permission)<li><span class="permission-check" aria-hidden="true">✓</span><span>{{ $permission->name }}</span></li>@endforeach</ul>
</details>
@empty
<p class="empty-role">Aucune permission accordée à ce rôle.</p>
@endforelse
</div>
@empty
<p class="empty-role">Aucun rôle attribué.</p>
@endforelse
</section>
<section class="card"><h2>Appareils</h2>@forelse($managedUser->devices as $device)<p><strong>{{ $device->name }}</strong> · {{ $device->platform }} · {{ $device->revoked_at ? 'Révoqué' : 'Autorisé' }}</p>@empty<p>Aucun appareil enregistré.</p>@endforelse</section>
<div class="actions">{{-- On ne montre que ce que la personne a le droit de faire (mêmes règles que le téléphone). --}}@can('update',$managedUser)<a class="button" href="{{ route('users.edit',$managedUser) }}">Modifier</a>@endcan {{-- Confirmation : l'ancien mot de passe ne marchera plus. --}}@can('resetPassword',$managedUser)<form method="post" action="{{ route('users.reset-password',$managedUser) }}" data-confirm="{{ 'Réinitialiser le mot de passe ? '.$managedUser->name.' ne pourra plus se connecter avec son mot de passe actuel et recevra un e-mail pour choisir lui-même son nouveau mot de passe.' }}">@csrf<button>Réinitialiser le mot de passe</button></form>@endcan @if($managedUser->hasTwoFactor() && ! auth()->user()->is($managedUser) && auth()->user()->hasPermission('users.manage'))<form method="post" action="{{ route('users.two-factor.reset',$managedUser) }}" data-confirm="Retirer la double authentification de ce compte ?">@csrf @method('DELETE')<button class="secondary">Retirer la double authentification</button></form>@endif @can('delete',$managedUser)<form method="post" action="{{ route('users.destroy',$managedUser) }}" data-confirm="Archiver ce compte ? Il pourra être restauré depuis les archives.">@csrf @method('DELETE')<button class="danger">Archiver</button></form>@endcan</div>
</main></body></html>
