{{-- PharmaCare est arrêté un moment pour une mise à jour. --}}
<x-error-page title="PharmaCare revient bientôt" text="Une mise à jour est en cours. Réessayez dans quelques minutes." button="Réessayer" :address="\App\Support\ErrorPage::retryAddress(request())" alone />
