import { Controller } from '@hotwired/stimulus';

/*
 * Pastilles de couleur (data-couleur="#rrggbb") : couleur posée par JavaScript,
 * l'attribut style étant interdit par la politique de sécurité (CSP).
 */
export default class extends Controller {
    connect() {
        this.element.querySelectorAll('[data-couleur]').forEach((pastille) => {
            if (/^#[0-9a-f]{6}$/i.test(pastille.dataset.couleur)) {
                pastille.style.backgroundColor = pastille.dataset.couleur;
            }
        });
    }
}
