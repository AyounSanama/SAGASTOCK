{{-- La cloche et ses messages. --}}
{{-- Ces pages montrent du stock : elles gardent son numéro, pour se recharger quand il change (stock-watch.js). --}}
@php($showsStock = request()->routeIs('dashboard', 'organizations.stocks.index', 'organizations.receipts.index', 'organizations.receipts.show', 'organizations.catalog.index', 'modules.dispensing', 'modules.reports'))
<details class="notification-center" data-notifications data-news-url="{{ route('notifications.news') }}" @if($showsStock) data-stock-version="{{ app(\App\Services\StockWatchService::class)->version(auth()->user()) }}" @endif data-url="{{ route('notifications.index') }}" data-token="{{ csrf_token() }}">
    <summary class="topbar-icon" aria-label="Notifications">
        <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
        @php($unreadCount = auth()->user()->unreadNotifications()->count())
        <span class="notification-count" data-notification-count @if(!$unreadCount) hidden @endif>{{ $unreadCount }}</span>
    </summary>
    <section class="notification-panel" aria-label="Centre de notifications">
        <header><h2>Notifications</h2><button type="button" class="secondary" data-notification-refresh>Actualiser</button></header>
        <button type="button" class="secondary" data-notification-read-all>Tout marquer comme lu</button>
        <p role="status" aria-live="polite" data-notification-status></p>
        <div data-notification-list></div>
        <button type="button" class="secondary" data-notification-more hidden>Charger la suite</button>
    </section>
</details>
