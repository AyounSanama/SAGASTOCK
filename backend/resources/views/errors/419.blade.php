{{-- Un formulaire est resté ouvert trop longtemps : il faut le rouvrir. --}}
<x-error-page title="La page a expiré" text="Elle est restée ouverte trop longtemps. Rien n’a été enregistré. Rouvrez la page et recommencez." button="Rouvrir la page" :address="\App\Support\ErrorPage::retryAddress(request())" />
