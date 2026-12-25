{{-- Lot E2 — Le code et les cases marchent ensemble, dans les deux sens. Rien ne change tant qu'on ne touche à rien. --}}
<script nonce="{{ Vite::cspNonce() }}">document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('.project-form [data-code-for]').forEach(select=>{
 const boxes=[...select.form.querySelectorAll(`[name="${select.dataset.codeFor}"]`)];
 const known=code=>boxes.some(box=>box.dataset.code===code);
 let before=select.value;
 // Un code choisi : sa case se coche, celle du code d'avant se décoche.
 select.addEventListener('change',()=>{
  const code=select.value;
  // L'ancienne valeur n'a pas de case : on ne décoche rien.
  if(code && !known(code)) return;
  boxes.forEach(box=>{if(box.type==='radio' || box.dataset.code===before) box.checked=false;if(code && box.dataset.code===code) box.checked=true});
  before=code;
 });
 // Une case touchée : le code suit. Avec plusieurs programmes, le premier code choisi reste.
 boxes.forEach(box=>box.addEventListener('change',()=>{
  const code=box.dataset.code;
  if(box.checked){if(box.type==='radio' || !known(select.value)) select.value=code}
  else if(select.value===code) select.value=boxes.find(other=>other.checked)?.dataset.code ?? '';
  before=select.value;
 }));
}));</script>
