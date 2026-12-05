import { Controller } from '@hotwired/stimulus';

/*
 * Recherche et choix du point relais. La recherche passe par le site (qui interroge Sendcloud) :
 * aucune carte ni script tiers dans le navigateur. Le point choisi est revérifié par le serveur.
 */
export default class extends Controller {
    static targets = ['codePostal', 'ville', 'liste', 'choix', 'message', 'bouton'];
    static values = { url: String };

    async rechercher(evenement) {
        evenement?.preventDefault();
        const codePostal = this.codePostalTarget.value.trim();
        if (!/^\d{5}$/.test(codePostal)) {
            this.afficherMessage('Indiquez un code postal à 5 chiffres.');
            this.codePostalTarget.focus();

            return;
        }

        this.boutonTarget.disabled = true;
        this.afficherMessage('Recherche des points relais…');
        try {
            const adresse = new URL(this.urlValue, window.location.origin);
            adresse.searchParams.set('code_postal', codePostal);
            adresse.searchParams.set('ville', this.villeTarget.value.trim());
            const reponse = await fetch(adresse, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const donnees = await reponse.json().catch(() => ({}));
            if (!reponse.ok) {
                this.afficherMessage(donnees.erreur || 'Recherche impossible pour le moment.');

                return;
            }
            this.afficherPoints(donnees.points || []);
        } catch {
            this.afficherMessage('Connexion interrompue : réessayez.');
        } finally {
            this.boutonTarget.disabled = false;
        }
    }

    /** Touche Entrée dans les champs de recherche : lance la recherche au lieu d'envoyer la commande. */
    entree(evenement) {
        if (evenement.key === 'Enter') {
            this.rechercher(evenement);
        }
    }

    afficherPoints(points) {
        this.choixTarget.value = '';
        if (points.length === 0) {
            this.listeTarget.replaceChildren();
            this.afficherMessage('Aucun point relais trouvé près de ce code postal. Essayez une commune voisine.');

            return;
        }
        this.afficherMessage(`${points.length} point(s) relais trouvé(s) : choisissez le vôtre.`);
        this.listeTarget.replaceChildren(...points.map((point, index) => {
            const element = document.createElement('li');
            element.className = 'relais';
            const id = `relais-${point.id}`;

            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'choix_point_relais';
            radio.id = id;
            radio.value = String(point.id);
            radio.addEventListener('change', () => { this.choixTarget.value = radio.value; });

            const etiquette = document.createElement('label');
            etiquette.htmlFor = id;
            const nom = document.createElement('strong');
            nom.textContent = point.nom;
            const adresse = document.createElement('span');
            adresse.textContent = `${point.adresse}, ${point.code_postal} ${point.ville}`;
            const details = document.createElement('span');
            details.className = 'relais__details';
            details.textContent = [point.transporteur, point.distance !== null ? `à ${(point.distance / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km` : null].filter(Boolean).join(' · ');
            etiquette.append(nom, adresse, details);

            element.append(radio, etiquette);
            if (point.horaires?.length) {
                const horaires = document.createElement('details');
                const resume = document.createElement('summary');
                resume.textContent = 'Horaires';
                const lignes = document.createElement('ul');
                point.horaires.forEach((ligne) => {
                    const item = document.createElement('li');
                    item.textContent = ligne;
                    lignes.appendChild(item);
                });
                horaires.append(resume, lignes);
                element.appendChild(horaires);
            }
            if (index === 0) {
                radio.checked = true;
                this.choixTarget.value = radio.value;
            }

            return element;
        }));
    }

    afficherMessage(message) {
        this.messageTarget.textContent = message;
    }
}
