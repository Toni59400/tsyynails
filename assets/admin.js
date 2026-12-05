/*
 * Point d'entrée JavaScript de l'administration (EasyAdmin).
 * La feuille de style admin.css est ajoutée par DashboardController::configureAssets() (balise <link>) :
 * un import CSS ici deviendrait un module « data: », refusé par la CSP de production.
 */

import { dessinerMains } from './press_on/rendu.js';

/*
 * Commandes de press-on : aperçu des mains (même rendu que le site) et pastilles de couleur.
 * Couleurs posées par JavaScript (CSSOM) : l'attribut style est interdit par la CSP.
 */
const TEINTES_PEAU = { 1: '#f6dcc8', 2: '#e9bf9f', 3: '#cf9b76', 4: '#a8714f', 5: '#7a4b33', 6: '#4f3022' };
document.querySelectorAll('[data-apercu-press-on]').forEach((conteneur) => {
    try {
        const configuration = JSON.parse(conteneur.dataset.apercuPressOn);
        dessinerMains(conteneur, { doigts: configuration.doigts || {}, peau: TEINTES_PEAU[configuration.peau] || TEINTES_PEAU[2] });
    } catch {
        conteneur.textContent = 'Aperçu indisponible.';
    }
});
document.querySelectorAll('[data-couleur]').forEach((pastille) => {
    if (/^#[0-9a-f]{6}$/i.test(pastille.dataset.couleur)) {
        pastille.style.backgroundColor = pastille.dataset.couleur;
    }
});

// Actions importantes (débit, refus, annulation) : confirmation avant l'envoi.
// Pas d'attribut onsubmit en ligne, interdit par la politique de sécurité (CSP).
document.addEventListener('submit', (evenement) => {
    const message = evenement.target.dataset?.confirmation;
    if (message && !window.confirm(message)) {
        evenement.preventDefault();
    }
});

/*
 * Import de photos en lot : les fichiers partent un par un (l'hébergement limite le nombre
 * de fichiers par requête), avec la progression et le résultat de chaque photo.
 */
document.addEventListener('submit', async (evenement) => {
    const formulaire = evenement.target;
    if (!(formulaire instanceof HTMLFormElement) || !formulaire.matches('[data-import-photos]')) {
        return;
    }
    evenement.preventDefault();

    const fichiers = [...formulaire.querySelector('input[type="file"]').files];
    if (fichiers.length === 0) {
        return;
    }

    const bouton = formulaire.querySelector('[data-import-bouton]');
    const zone = formulaire.querySelector('[data-import-progression]');
    const resume = formulaire.querySelector('[data-import-resume]');
    const barre = formulaire.querySelector('[data-import-barre]');
    const liste = formulaire.querySelector('[data-import-liste]');

    bouton.disabled = true;
    zone.hidden = false;
    liste.replaceChildren();
    barre.max = fichiers.length;
    barre.value = 0;

    // Réglages communs à tout le lot (sans le champ fichiers).
    const reglages = new FormData(formulaire);
    reglages.delete('photos');

    let reussies = 0;
    for (const [index, fichier] of fichiers.entries()) {
        resume.textContent = `Envoi ${index + 1} sur ${fichiers.length}…`;
        const ligne = document.createElement('li');
        ligne.textContent = fichier.name;
        liste.appendChild(ligne);

        const donnees = new FormData();
        for (const [cle, valeur] of reglages.entries()) {
            donnees.append(cle, valeur);
        }
        donnees.append('photo', fichier);

        try {
            const reponse = await fetch(formulaire.dataset.url, { method: 'POST', body: donnees, credentials: 'same-origin' });
            const resultat = await reponse.json().catch(() => ({}));
            if (reponse.ok) {
                reussies++;
                ligne.classList.add('import-photos__ok');
                ligne.textContent = `${fichier.name} : importée`;
            } else {
                ligne.classList.add('import-photos__erreur');
                ligne.textContent = `${fichier.name} : ${resultat.erreur ?? 'refusée'}`;
            }
        } catch {
            ligne.classList.add('import-photos__erreur');
            ligne.textContent = `${fichier.name} : connexion interrompue, réessayez`;
        }
        barre.value = index + 1;
    }

    resume.textContent = `${reussies} photo(s) importée(s) sur ${fichiers.length}.`;
    if (reussies > 0) {
        const lien = document.createElement('a');
        lien.href = formulaire.dataset.urlPhotos;
        lien.textContent = ' Voir les photos et compléter les descriptions';
        resume.appendChild(lien);
    }
    formulaire.querySelector('input[type="file"]').value = '';
    bouton.disabled = false;
});

/*
 * Affiche des champs seulement quand une case est cochée (ex. : « RDV duo ? » du nouveau rendez-vous).
 * Même balisage que le contrôleur Stimulus du site (data-afficher-si-coche-target="case" / "bloc"),
 * Stimulus n'étant pas chargé dans l'admin. Sans JavaScript, tous les champs restent visibles.
 */
function basculerBlocs(conteneur) {
    const coche = conteneur.querySelector('[data-afficher-si-coche-target="case"]')?.checked ?? true;
    conteneur.querySelectorAll('[data-afficher-si-coche-target="bloc"]').forEach((bloc) => {
        bloc.hidden = !coche;
    });
}
document.querySelectorAll('[data-controller~="afficher-si-coche"]').forEach(basculerBlocs);
document.addEventListener('change', (evenement) => {
    const conteneur = evenement.target instanceof Element ? evenement.target.closest('[data-controller~="afficher-si-coche"]') : null;
    if (conteneur && evenement.target.matches('[data-afficher-si-coche-target="case"]')) {
        basculerBlocs(conteneur);
    }
});

// Boutons dont l'action se confirme (un formulaire peut en avoir plusieurs) et bouton « Copier » d'un champ.
document.addEventListener('click', (evenement) => {
    const confirmer = evenement.target.closest?.('[data-confirmer]');
    if (confirmer && !window.confirm(confirmer.dataset.confirmer)) {
        evenement.preventDefault();
        return;
    }

    const copier = evenement.target.closest?.('[data-copier]');
    // Sans valeur, l'attribut désigne le champ lui-même (copie au clic).
    const champ = copier?.dataset.copier ? document.querySelector(copier.dataset.copier) : copier;
    if (champ) {
        champ.select();
        navigator.clipboard?.writeText(champ.value).then(() => {
            if (champ !== copier) {
                copier.textContent = 'Copié ✓';
            }
        }, () => {});
    }
});
