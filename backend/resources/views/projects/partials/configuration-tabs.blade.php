{{-- Les onglets : projets, bailleurs, programmes, référentiel, produits. --}}
@php
    $projectTab = $activeTab ?? 'projects';
@endphp
<nav class="project-config-tabs" aria-label="Configuration des projets">
    <a class="{{ $projectTab === 'projects' ? 'active' : '' }}" href="{{ route('modules.projects') }}">
        <span class="material-symbols-outlined">work</span>
        Projets
    </a>
    <a class="{{ $projectTab === 'donors' ? 'active' : '' }}" href="{{ route('modules.funding', ['section' => 'donors']) }}">
        <span class="material-symbols-outlined">account_balance</span>
        Bailleurs
    </a>
    <a class="{{ $projectTab === 'programs' ? 'active' : '' }}" href="{{ route('modules.funding', ['section' => 'programs']) }}">
        <span class="material-symbols-outlined">folder_open</span>
        Programmes
    </a>
    <a class="{{ $projectTab === 'medical' ? 'active' : '' }}" href="{{ route('projects.medical-references') }}">
        <span class="material-symbols-outlined">account_tree</span>
        Référentiel médical
    </a>
    <a class="{{ $projectTab === 'products' ? 'active' : '' }}" href="{{ route('projects.products.index') }}">
        <span class="material-symbols-outlined">medication</span>
        Produits
    </a>
</nav>

@once
    @push('styles')
        <style>
            .project-config-tabs{display:grid;grid-template-columns:repeat(5,minmax(max-content,1fr));gap:6px;overflow-x:auto;scrollbar-width:none;margin:0 0 20px;padding:5px;border:1px solid var(--pc-color-border);border-radius:14px;background:var(--pc-color-surface);box-shadow:var(--pc-shadow-card)}
            .project-config-tabs a{min-height:44px;padding:0 12px;white-space:nowrap;display:flex;align-items:center;justify-content:center;gap:8px;border:1px solid transparent;border-radius:10px;color:var(--pc-color-text-muted);font-size:13px;font-weight:700;transition:background .15s,border-color .15s,color .15s}
            .project-config-tabs a:hover{background:var(--pc-color-background);color:var(--pc-color-text)}
            .project-config-tabs a.active{border-color:var(--pc-color-primary);background:var(--pc-color-primary-soft);color:var(--pc-color-primary-text)}
            .project-config-tabs .material-symbols-outlined{font-size:19px}
            .project-config-tabs::-webkit-scrollbar{display:none}
            /* Petit écran : sans les dessins, les cinq mots tiennent mieux. */
            @media(max-width:1050px){.project-config-tabs .material-symbols-outlined{display:none}}
        </style>
    @endpush
@endonce
