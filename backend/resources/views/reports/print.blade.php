{{--
    Le rapport seul, prêt à imprimer. Dans la fenêtre d'impression, choisir
    « Enregistrer au format PDF » donne le fichier PDF. A4 paysage.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $filename }}</title>
<link rel="icon" href="{{ asset('images/pharmacare-logo-rapport.png') }}">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600&display=swap">
<style>
body{margin:0;background:#F7F8F5;font-family:Inter,system-ui,sans-serif;color:#1F2937}
.print-bar{position:sticky;top:0;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 24px;background:#fff;border-bottom:1px solid #E5E7EB}
.print-bar p{margin:0;color:#6B7280;font-size:14px}
.print-bar button{min-height:36px;padding:0 16px;border:0;border-radius:8px;background:#A46224;color:#fff;font:600 14px Inter,sans-serif;cursor:pointer}
.print-bar button:hover{background:#8A5220}
.sheet{max-width:1100px;margin:24px auto;padding:0 16px}
@page{size:A4 landscape;margin:12mm 14mm 16mm;
  /* Le pied gris de chaque page, comme dans le modèle : titre à gauche, page à droite. */
  @bottom-left{content:"{!! e(addslashes('PharmaCare · '.$report['title'].' · '.$report['period']['label']), false) !!}";font:9pt Inter,sans-serif;color:#6B7280}
  @bottom-right{content:"Page " counter(page) " / " counter(pages);font:9pt Inter,sans-serif;color:#6B7280}
}
@media print{
  body{background:#fff}
  .print-bar{display:none}
  .sheet{max-width:none;margin:0;padding:0}
  .pc-report{border:0!important;box-shadow:none!important;border-radius:0!important;padding:0!important;max-width:none!important}
  .pc-report__foot{display:none!important}
  .pc-report thead{display:table-header-group}
  .pc-report tr{break-inside:avoid}
  .pc-report h4,.pc-report__panels{break-after:avoid}
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
</style>
</head>
<body>
<div class="print-bar"><p>Pour un PDF : « Imprimer », puis la destination « Enregistrer au format PDF ».</p><button type="button" data-print>Imprimer / PDF</button></div>
<main class="sheet">@include('reports._document', ['report' => $report])</main>
{{-- Cette page ne charge pas les scripts du site : son bouton est branché ici. --}}
<script nonce="{{ Vite::cspNonce() }}">document.querySelector('[data-print]').addEventListener('click', () => window.print());</script>
@if(request()->boolean('auto'))
<script nonce="{{ Vite::cspNonce() }}">window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
@endif
</body>
</html>
