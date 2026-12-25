/* Le comportement commun des fenêtres de formulaire, le même pour toutes les pages. */
document.addEventListener('DOMContentLoaded', () => {
  const snapshots = new WeakMap();
  const signature = sheet => JSON.stringify([...sheet.querySelectorAll('input,select,textarea')]
    .filter(field => !['_token', '_method'].includes(field.name))
    .map(field => [field.name, field.type === 'checkbox' || field.type === 'radio'
      ? field.checked : field.multiple ? [...field.selectedOptions].map(option => option.value) : field.value]));
  const close = sheet => {
    if (sheet.dataset.submitting === 'true') return;
    if (snapshots.has(sheet) && snapshots.get(sheet) !== signature(sheet)
        && !window.confirm(window.pcTranslate?.('Abandonner les modifications ?') ?? 'Abandonner les modifications ?')) return;
    sheet.close();
  };
  document.querySelectorAll('.form-sheet').forEach(sheet => {
    // On sort les boutons de la partie qui défile. Ils restent liés à leur formulaire.
    const panel = sheet.querySelector('.form-sheet-panel');
    const actions = sheet.querySelector('.sheet-actions, .form-sheet-actions, .wizard-footer');
    if (actions && !actions.closest('.form-sheet-footer')) {
      const form = actions.closest('form');
      if (form) {
        form.id ||= `${sheet.id}-form`;
        actions.querySelectorAll('button,input,select,textarea').forEach(control => control.setAttribute('form', form.id));
      }
      const footer = actions.tagName === 'FOOTER' ? actions : document.createElement('footer');
      footer.classList.add('form-sheet-footer');
      if (footer !== actions) footer.append(actions);
      panel.append(footer);
    }
    sheet.querySelectorAll('form[data-facility-workflow]').forEach(form => {
      const grid = form.querySelector('.form-grid');
      if (!grid) return;
      const labels = ['Informations', 'Classification', 'Localisation', 'Résumé'];
      const stepper = document.createElement('ol');
      stepper.className = 'form-stepper';
      stepper.setAttribute('aria-label', 'Étapes du formulaire');
      const steps = labels.map((label, index) => {
        const section = document.createElement('section');
        section.dataset.formStep = String(index);
        section.setAttribute('aria-label', label);
        section.className = index === 3 ? '' : 'form-grid';
        return section;
      });
      [...grid.children].forEach(field => {
        const name = field.querySelector('[name]')?.name;
        // AM-162 : champs V1 de l'Admin Projet regroupés dans « Classification ».
        const step = ['facility_type', 'care_level', 'care_level_ids[]', 'facility_category_id', 'target_population_ids[]',
          'pathology_ids[]', 'order_period_months'].includes(name) ? 1
          : ['phone', 'email', 'address', 'region', 'district', 'locality', 'latitude', 'longitude'].includes(name) ? 2 : 0;
        steps[step].append(field);
      });
      grid.replaceWith(stepper, ...steps);
      const footer = sheet.querySelector('.form-sheet-footer > div');
      if (!footer) return;
      const submit = [...footer.querySelectorAll('button')].find(button => button.type === 'submit');
      const previous = document.createElement('button');
      previous.type = 'button'; previous.className = 'btn btn-outline'; previous.textContent = 'Précédent';
      const next = document.createElement('button');
      next.type = 'button'; next.className = 'btn btn-primary'; next.textContent = 'Continuer';
      // « Précédent » à gauche, comme partout : il passe avant les autres boutons.
      footer.prepend(previous);
      footer.append(next);
      let current = 0;
      // Zone de message visible dans la fenêtre, placée juste sous les étapes.
      const stepMessage = document.createElement('p');
      stepMessage.className = 'notice error';
      stepMessage.setAttribute('role', 'alert');
      stepMessage.hidden = true;
      stepper.after(stepMessage);
      const showMessage = text => { stepMessage.textContent = text; stepMessage.hidden = !text; };
      // Vérifie une étape avant de la quitter : champs obligatoires, puis blocs de cases
      // (niveaux, populations, pathologies) qui demandent au moins une case cochée.
      const valid = index => {
        showMessage('');
        const invalid = [...steps[index].querySelectorAll('input,select,textarea')].find(field => !field.checkValidity());
        if (invalid) { invalid.reportValidity(); return false; }
        const emptyChoice = [...steps[index].querySelectorAll('[data-required-choice]')]
          .find(box => !box.querySelector('input[type=checkbox]:checked:not(:disabled)'));
        if (emptyChoice) {
          showMessage(emptyChoice.dataset.requiredChoice);
          emptyChoice.scrollIntoView({ block: 'nearest' });
          return false;
        }
        return true;
      };
      const render = () => {
        steps.forEach((step, index) => { step.hidden = index !== current; });
        [...stepper.querySelectorAll('button')].forEach((button, index) => {
          if (index === current) button.setAttribute('aria-current', 'step');
          else button.removeAttribute('aria-current');
          // L'état de l'étape, pour sa couleur : faite, en cours ou à venir.
          button.dataset.state = index < current ? 'done' : index === current ? 'current' : 'todo';
        });
        previous.hidden = current === 0; next.hidden = current === 3;
        if (submit) submit.hidden = current !== 3;
        if (current === 3) {
          const summary = document.createElement('dl'); summary.className = 'form-summary';
          steps.slice(0, 3).forEach(step => step.querySelectorAll('label.field,fieldset.field').forEach(label => {
            if (label.tagName === 'FIELDSET') {
              // Bloc de champs (paramètres d'approvisionnement) : ses champs sont résumés un par un.
              if (!label.querySelector('input[type=checkbox],input[type=radio]')) return;
              const term = document.createElement('dt');
              term.textContent = label.querySelector('legend')?.textContent || 'Sélection';
              const value = document.createElement('dd');
              value.textContent = [...label.querySelectorAll('input:checked:not(:disabled)')]
                .map(input => input.closest('label')?.textContent.trim()).filter(Boolean).join(', ') || '—';
              summary.append(term, value);
              return;
            }
            const field = label.querySelector('input,select,textarea');
            if (!field || field.type === 'hidden') return;
            const term = document.createElement('dt');
            term.textContent = label.firstChild?.textContent.trim() || label.textContent.trim() || field.name;
            const value = document.createElement('dd');
            value.textContent = field.type === 'checkbox' ? (field.checked ? 'Oui' : 'Non')
              : field.tagName === 'SELECT' ? [...field.selectedOptions].map(option => option.textContent).join(', ') || '—'
              : field.value || '—';
            summary.append(term, value);
          }));
          steps[3].replaceChildren(summary);
        }
      };
      const go = target => {
        if (target > current) {
          for (let index = current; index < target; index++) {
            current = index; render();
            if (!valid(index)) return;
          }
        }
        current = target; render();
      };
      labels.forEach((label, index) => {
        const item = document.createElement('li'); const button = document.createElement('button');
        button.type = 'button'; button.textContent = `${index + 1}. ${label}`;
        button.addEventListener('click', () => go(index)); item.append(button); stepper.append(item);
      });
      previous.addEventListener('click', () => go(current - 1));
      next.addEventListener('click', () => go(current + 1));
      form.noValidate = true;
      // Après un refus du serveur : on ouvre directement l'étape du premier champ en erreur.
      const errorBox = form.querySelector('[data-form-errors]');
      if (errorBox) {
        const names = (errorBox.dataset.errorFields || '').split(',').filter(Boolean)
          .map(name => name === 'care_level_id' ? 'care_level_ids' : name);
        const errorStep = steps.findIndex(step => names.some(name =>
          step.querySelector(`[name="${name}"], [name="${name}[]"]`)));
        if (errorStep >= 0) current = errorStep;
      }
      form.addEventListener('submit', event => {
        if (current !== 3) { event.preventDefault(); go(current + 1); return; }
        for (let index = 0; index < 3; index++) {
          current = index; render();
          if (!valid(index)) { event.preventDefault(); return; }
        }
        current = 3; render();
      });
      render();
    });
    snapshots.set(sheet, signature(sheet));
    // Une page vient de remplir la fenêtre : c'est le nouveau point de départ.
    sheet.addEventListener('sheet:filled', () => snapshots.set(sheet, signature(sheet)));
    if (sheet.hasAttribute('data-sheet-auto-open') && !sheet.open) sheet.showModal();
    sheet.addEventListener('cancel', event => { event.preventDefault(); close(sheet); });
    sheet.addEventListener('click', event => { if (event.target === sheet) close(sheet); });
    sheet.querySelectorAll('[data-sheet-close]').forEach(button => button.addEventListener('click', () => close(sheet)));
    sheet.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
      // On attend un instant : la page peut encore annuler l'envoi.
      queueMicrotask(() => {
        if (!event.defaultPrevented) sheet.dataset.submitting = 'true';
      });
    }));
  });
  document.querySelectorAll('[data-sheet-open]').forEach(button => button.addEventListener('click', () => {
    const sheet = document.getElementById(button.dataset.sheetOpen);
    if (sheet && !sheet.open) {
      sheet.dataset.submitting = 'false';
      sheet.showModal();
    }
  }));
});
