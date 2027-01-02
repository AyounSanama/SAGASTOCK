{{-- Trop d'essais en peu de temps. --}}
<x-error-page title="Trop d’essais" text="Attendez une minute, puis réessayez." button="Réessayer" :address="\App\Support\ErrorPage::retryAddress(request())" />
