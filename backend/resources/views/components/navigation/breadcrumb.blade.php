{{-- Le chemin en haut de chaque page. --}}
@php
    $pageTitle = html_entity_decode(trim($__env->yieldContent('page-title', 'PharmaCare')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $breadcrumbItems = collect([
        ['label' => 'Tableau de bord', 'url' => route('dashboard')],
        $pageTitle !== 'Tableau de bord' && $pageTitle !== 'PharmaCare' ? ['label' => $pageTitle] : null,
    ])->filter()->values()->all();
    // Les pages du menu n'ont pas besoin de chemin : leur titre et le menu suffisent.
    $isMenuPage = request()->routeIs(
        'dashboard', 'sago.dashboard', 'modules.*', 'settings.show', 'profile.show', 'users.index', 'projects.mine',
        'projects.standard-list.show', 'projects.medical-references', 'projects.products.index', 'organizations.missions.show',
        'organizations.stocks.index', 'organizations.receipts.index', 'organizations.dispensations.index',
        'organizations.inventories.index', 'organizations.orders.index', 'organizations.reports.index',
        'configuration.organization', 'configuration.platform-standards.index', 'organizations.projects.funding.index', 'sago.audit*', 'reports.*', 'synchronization.*',
    ) && ! request()->routeIs('modules.kits');
@endphp
@unless($isMenuPage)
<x-app-breadcrumb class="portal-breadcrumb" :items="$breadcrumbItems" />
@endunless
