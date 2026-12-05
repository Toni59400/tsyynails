import { Controller } from '@hotwired/stimulus';
import { dessinerMains } from '../press_on/rendu.js';

/*
 * Aperçu (lecture seule) des mains avec les press-on d'une commande ou du kit en cours :
 * récapitulatif, page de suivi. La configuration est la copie figée calculée par le serveur.
 */
export default class extends Controller {
    static values = { configuration: Object, peaux: Object };

    connect() {
        const configuration = this.configurationValue;
        dessinerMains(this.element, {
            doigts: configuration.doigts || {},
            peau: this.peauxValue[configuration.peau] || '#e9bf9f',
        });
    }
}
