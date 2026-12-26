{{-- Le dessin des interrupteurs de la page « Paramètres ». --}}
@push('styles')<style>
.rights-list{display:grid;margin:16px 0 0;padding:0;list-style:none}
.rights-list li{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-top:1px solid var(--pc-color-border)}
.rights-list li>div{min-width:0}.rights-list strong{display:block;font-size:14px}.rights-list small{color:var(--pc-color-text-muted);font-size:12.5px}.rights-list form{margin:0}
/* « btn- » dans le nom : le style général des boutons ne le recolore pas. */
body.pc-app button.rights-btn-switch,button.rights-btn-switch{position:relative;display:block!important;flex:none;width:52px!important;min-width:52px!important;height:30px!important;min-height:30px!important;padding:0!important;border:1px solid var(--pc-color-control-border)!important;border-radius:99px!important;background:var(--pc-status-neutral-bg)!important;box-shadow:none!important;cursor:pointer}
.rights-btn-switch span{position:absolute;top:3px;left:3px;width:22px;height:22px;border-radius:50%;background:var(--pc-color-text-muted);transition:transform .15s}
body.pc-app button.rights-btn-switch[aria-checked=true],button.rights-btn-switch[aria-checked=true]{background:var(--pc-color-primary-strong)!important;border-color:var(--pc-color-primary-strong)!important}
.rights-btn-switch[aria-checked=true] span{transform:translateX(22px);background:#FFFFFF}
body.pc-app button.rights-btn-switch:disabled,button.rights-btn-switch:disabled{cursor:not-allowed;opacity:.5}
.rights-blocked{display:block}
.rights-btn-switch:focus-visible{outline:3px solid var(--pc-color-primary);outline-offset:2px}
</style>@endpush
