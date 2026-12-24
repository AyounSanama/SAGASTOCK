<?php

/*
 * En production, un portier (proxy) reçoit souvent le HTTPS et passe la demande au site.
 * On donne ici SON adresse, pour croire ce qu'il dit (« la personne est en HTTPS », son adresse IP).
 * Vide : on ne croit personne. N'importe qui pourrait mentir sinon.
 */
return [

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
