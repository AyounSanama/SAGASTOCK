<?php

/* Les protections du site (lot F4, 24/12/2026). */
return [

    // « true » : le navigateur signale ce que la règle CSP bloquerait, sans rien bloquer. Utile pour un essai.
    'csp_report_only' => (bool) env('CSP_REPORT_ONLY', false),

];
