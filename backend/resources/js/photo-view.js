/*
 * La fenêtre « Voir l'ordonnance » : elle montre la photo, l'agrandit et la tourne.
 * La photo est demandée au serveur à l'ouverture, et oubliée à la fermeture.
 */
const t = (value) => window.pcTranslate?.(value) ?? value;

document.addEventListener('DOMContentLoaded', () => {
    const sheet = document.getElementById('photo-view');
    if (!sheet) return;
    const find = (name) => sheet.querySelector(`[data-photo-${name}]`);
    const [stage, paper, image, pdf, message, tools] = ['stage', 'paper', 'image', 'pdf', 'message', 'tools'].map(find);
    let zoom = 1;
    let turn = 0;

    /** Pose la photo au milieu, à la bonne taille. Tournée sur le côté, elle échange sa largeur et sa hauteur. */
    const draw = () => {
        if (!image.naturalWidth) return;
        const side = turn % 180 !== 0;
        const shape = side ? image.naturalWidth / image.naturalHeight : image.naturalHeight / image.naturalWidth;
        const width = Math.min(stage.clientWidth, stage.clientHeight / shape) * zoom;
        paper.style.width = `${width}px`;
        paper.style.height = `${width * shape}px`;
        image.style.width = `${side ? width * shape : width}px`;
        image.style.transform = `translate(-50%, -50%) rotate(${turn}deg)`;
    };
    /** Montre un seul morceau : la photo, le PDF ou le petit message. */
    const show = (piece, text = '') => {
        paper.hidden = piece !== paper;
        tools.hidden = piece !== paper;
        pdf.hidden = piece !== pdf;
        message.hidden = piece !== message;
        message.textContent = t(text);
    };

    image.addEventListener('load', () => {
        show(paper);
        draw();
    });
    image.addEventListener('error', () => show(message, 'La photo ne peut pas être ouverte. Réessayez.'));
    window.addEventListener('resize', draw);

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-photo-url]');
        if (button) {
            sheet.querySelector('h2').textContent = `${t('Ordonnance')} ${button.dataset.photoReference}`;
            find('info').textContent = button.dataset.photoInfo;
            [zoom, turn] = [1, 0];
            if (button.dataset.photoPdf === '1') {
                show(pdf);
                // « toolbar=0 » : le lecteur du navigateur cache son bouton « Enregistrer ».
                pdf.src = `${button.dataset.photoUrl}#toolbar=0`;
            } else {
                show(message, 'Ouverture de la photo…');
                image.src = button.dataset.photoUrl;
            }
        }
        const tool = event.target.closest?.('[data-photo-tool]')?.dataset.photoTool;
        if (!tool) return;
        if (tool === 'turn') turn = (turn + 90) % 360;
        else zoom = Math.min(4, Math.max(1, zoom + (tool === 'more' ? 0.5 : -0.5)));
        draw();
    });

    // Fenêtre fermée : la photo ne reste pas dans la page.
    sheet.addEventListener('close', () => {
        image.removeAttribute('src');
        pdf.removeAttribute('src');
    });
});
