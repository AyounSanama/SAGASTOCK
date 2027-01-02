{{-- La fenêtre de la photo d'ordonnance : voir resources/js/photo-view.js. --}}
<style>
.photo-stage{height:min(50vh,560px);overflow:auto;display:flex;background:var(--pc-color-background);border:1px solid var(--pc-color-border);border-radius:12px}
.photo-stage [hidden],.photo-tools[hidden]{display:none!important}
.photo-paper{position:relative;flex:none;margin:auto}
.photo-paper img{position:absolute;top:50%;left:50%;max-width:none;height:auto}
.photo-pdf{width:100%;height:100%;border:0}
.photo-message{margin:auto;padding:20px;text-align:center;color:var(--pc-color-text-muted)}
.photo-tools{display:flex;gap:8px;margin-right:auto}
.photo-tools .btn{width:44px;padding:0}
</style>
<x-form-sheet id="photo-view" title="Ordonnance" width="760px">
    <p class="muted" data-photo-info style="margin:0 0 12px"></p>
    <div class="photo-stage" data-photo-stage tabindex="0" role="group" aria-label="Photo de l’ordonnance">
        <div class="photo-paper" data-photo-paper hidden><img data-photo-image alt="Photo de l’ordonnance"></div>
        <iframe class="photo-pdf" data-photo-pdf title="Photo de l’ordonnance" hidden></iframe>
        <p class="photo-message" data-photo-message role="status"></p>
    </div>
    <div class="sheet-actions">
        <div class="photo-tools" data-photo-tools hidden>
            <button type="button" class="btn outline app-button--secondary" data-photo-tool="less" title="Réduire" aria-label="Réduire"><span class="material-symbols-outlined" aria-hidden="true">zoom_out</span></button>
            <button type="button" class="btn outline app-button--secondary" data-photo-tool="more" title="Agrandir" aria-label="Agrandir"><span class="material-symbols-outlined" aria-hidden="true">zoom_in</span></button>
            <button type="button" class="btn outline app-button--secondary" data-photo-tool="turn" title="Tourner" aria-label="Tourner"><span class="material-symbols-outlined" aria-hidden="true">rotate_right</span></button>
        </div>
        <button type="button" class="btn outline app-button--secondary" data-sheet-close="photo-view">Fermer</button>
    </div>
</x-form-sheet>
