import { Controller } from '@hotwired/stimulus';
import { ongleEchelleReelle } from '../press_on/rendu.js';

/*
 * Guide des tailles à l'échelle réelle.
 *
 * Un écran ne connaît pas sa propre taille physique (le « mm » du CSS vaut 3,78 px sur tous les écrans),
 * d'où l'étalonnage : la cliente pose une carte au format bancaire (85,60 × 53,98 mm, norme ISO/IEC 7810 ID-1)
 * contre l'écran et ajuste le rectangle jusqu'à ce qu'il ait exactement la taille de la carte.
 * L'échelle obtenue (pixels par millimètre) est gardée dans ce navigateur (localStorage, aucune donnée personnelle).
 *
 * Ensuite, pour chaque doigt, le contour de la capsule est dessiné en taille réelle : la cliente pose son doigt
 * à plat dessus et choisit la taille qui couvre son ongle d'un bord à l'autre.
 *
 * Sans JavaScript, les listes de tailles restent utilisables (cliente qui connaît ses tailles).
 *
 * Guide des tailles (page publique) : memoriser = vrai garde aussi les tailles choisies dans ce navigateur,
 * pour les retrouver dans le tunnel de commande (pré-remplies si la cliente n'a encore rien choisi),
 * et la cible « resume » affiche le récapitulatif à copier.
 */
const CARTE_LARGEUR_MM = 85.6;
const CARTE_HAUTEUR_MM = 53.98;
const CLE_ECHELLE = 'tsyy.pressOn.pxParMm';
const CLE_TAILLES = 'tsyy.pressOn.tailles';
const ECHELLE_CSS = 96 / 25.4;

export default class extends Controller {
    static targets = ['carte', 'curseur', 'etalonnage', 'guide', 'ligne', 'dessin', 'choix', 'mesure', 'mainDroite', 'differentes', 'echelle', 'modeMesure', 'resume', 'copie'];
    static values = { tailles: Object, memoriser: { type: Boolean, default: false } };

    connect() {
        // Tailles triées de la plus large à la plus étroite : [[numéro, largeur], …]
        this.liste = Object.entries(this.taillesValue).map(([numero, largeur]) => [numero, Number(largeur)]).sort((a, b) => b[1] - a[1]);
        const memorisee = Number(window.localStorage?.getItem(CLE_ECHELLE));
        this.pxParMm = memorisee > 1 && memorisee < 20 ? memorisee : ECHELLE_CSS;
        this.curseurTarget.value = this.pxParMm;
        this.element.classList.add('guide-tailles--js');
        this.reprendre();
        this.basculerMains();
        this.dessinerCarte();
        if (memorisee > 1) {
            // Déjà étalonné sur cet appareil : on peut passer directement aux tailles.
            this.etalonnageTarget.dataset.dejaFait = 'oui';
        }
        this.dessinerTout();
        this.resumer();
    }

    /** Tailles déjà prises sur le guide : reprises seulement si aucune n'est encore choisie ici. */
    reprendre() {
        const listes = this.ligneTargets.map((ligne) => ligne.querySelector('select'));
        if (listes.some((liste) => liste.value !== '')) {
            return;
        }
        let gardees = null;
        try {
            gardees = JSON.parse(window.localStorage?.getItem(CLE_TAILLES) ?? 'null');
        } catch {
            return;
        }
        if (!gardees || typeof gardees.tailles !== 'object') {
            return;
        }
        this.differentesTarget.checked = Boolean(gardees.differentes);
        listes.forEach((liste) => {
            const valeur = String(gardees.tailles[liste.closest('[data-taille-ongles-target="ligne"]').dataset.doigt] ?? '');
            if (valeur !== '' && [...liste.options].some((option) => option.value === valeur)) {
                liste.value = valeur;
            }
        });
    }

    /** Après chaque changement : mémorisation (guide) et récapitulatif. */
    apresChangement() {
        if (this.memoriserValue) {
            const tailles = {};
            this.lignesActives().forEach((ligne) => {
                const valeur = ligne.querySelector('select').value;
                if (valeur !== '') {
                    tailles[ligne.dataset.doigt] = valeur;
                }
            });
            try {
                window.localStorage?.setItem(CLE_TAILLES, JSON.stringify({ differentes: this.differentesTarget.checked, tailles }));
            } catch {
                // Navigation privée : les tailles ne sont simplement pas gardées.
            }
        }
        this.resumer();
    }

    lignesActives() {
        return this.ligneTargets.filter((ligne) => !ligne.querySelector('select').disabled);
    }

    /** Récapitulatif « Vos tailles » (guide uniquement). */
    resumer() {
        if (!this.hasResumeTarget) {
            return;
        }
        const differentes = this.differentesTarget.checked;
        const lignes = this.lignesActives();
        const elements = lignes.map((ligne) => {
            const valeur = ligne.querySelector('select').value;
            const largeur = Number(this.taillesValue[valeur]);
            const nom = differentes ? `${ligne.dataset.nom} ${ligne.dataset.doigt.startsWith('g') ? 'gauche' : 'droit'}` : ligne.dataset.nom;
            return { nom, valeur, texte: largeur ? `taille ${valeur} · ${largeur.toLocaleString('fr-FR')} mm` : 'à choisir' };
        });
        const liste = this.resumeTarget.querySelector('[data-liste]');
        liste.replaceChildren(...elements.map(({ nom, texte }) => {
            const li = document.createElement('li');
            const strong = document.createElement('strong');
            strong.textContent = `${nom} : `;
            li.append(strong, texte);
            return li;
        }));
        const complet = elements.length > 0 && elements.every(({ valeur }) => valeur !== '');
        this.resumeTarget.dataset.complet = complet ? 'oui' : 'non';
        this.resumeTarget.querySelectorAll('[data-si-complet]').forEach((bloc) => { bloc.hidden = !complet; });
        this.texteResume = elements.map(({ nom, texte }) => `${nom} : ${texte}`).join('\n');
    }

    async copier() {
        const texte = `Mes tailles d'ongles\n${this.texteResume ?? ''}`;
        try {
            await navigator.clipboard.writeText(texte);
            if (this.hasCopieTarget) {
                this.copieTarget.textContent = 'Tailles copiées';
            }
        } catch {
            if (this.hasCopieTarget) {
                this.copieTarget.textContent = 'Copie impossible : notez vos tailles ci-dessus';
            }
        }
    }

    ajuster() {
        this.pxParMm = Number(this.curseurTarget.value);
        this.dessinerCarte();
    }

    affiner(evenement) {
        this.pxParMm = Math.min(20, Math.max(1.5, this.pxParMm + Number(evenement.params.pas)));
        this.curseurTarget.value = this.pxParMm;
        this.dessinerCarte();
    }

    dessinerCarte() {
        this.carteTarget.style.width = `${CARTE_LARGEUR_MM * this.pxParMm}px`;
        this.carteTarget.style.height = `${CARTE_HAUTEUR_MM * this.pxParMm}px`;
    }

    valider() {
        try {
            window.localStorage?.setItem(CLE_ECHELLE, String(this.pxParMm));
        } catch {
            // Navigation privée : l'échelle n'est simplement pas mémorisée.
        }
        this.guideTarget.hidden = false;
        this.dessinerTout();
        this.guideTarget.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        this.guideTarget.querySelector('select')?.focus({ preventScroll: true });
    }

    basculerMains() {
        const differentes = this.differentesTarget.checked;
        this.mainDroiteTargets.forEach((bloc) => {
            bloc.hidden = !differentes;
            bloc.querySelectorAll('select').forEach((liste) => { liste.disabled = !differentes; });
        });
        this.element.querySelectorAll('[data-libelle-main]').forEach((libelle) => {
            libelle.hidden = !differentes;
        });
        if (this.liste) {
            this.apresChangement();
        }
    }

    basculerMesure() {
        const visible = this.modeMesureTarget.checked;
        this.mesureTargets.forEach((champ) => { champ.closest('[data-champ-mesure]').hidden = !visible; });
    }

    changer(evenement) {
        this.dessinerLigne(evenement.target.closest('[data-taille-ongles-target="ligne"]'));
        this.apresChangement();
    }

    /** Boutons « plus étroit » / « plus large » : taille voisine. */
    pas(evenement) {
        const ligne = evenement.target.closest('[data-taille-ongles-target="ligne"]');
        const liste = ligne.querySelector('select');
        const index = this.liste.findIndex(([numero]) => numero === liste.value);
        const suivant = index === -1 ? Math.floor(this.liste.length / 2) : index + Number(evenement.params.sens);
        if (suivant >= 0 && suivant < this.liste.length) {
            liste.value = this.liste[suivant][0];
            this.dessinerLigne(ligne);
            this.apresChangement();
        }
    }

    /** Mesure au mètre ruban : la plus petite capsule qui couvre la largeur mesurée. */
    mesurer(evenement) {
        const mm = Number(String(evenement.target.value).replace(',', '.'));
        if (!(mm > 3 && mm < 30)) {
            return;
        }
        const couvrantes = this.liste.filter(([, largeur]) => largeur >= mm - 0.2);
        const choix = couvrantes.length ? couvrantes[couvrantes.length - 1] : this.liste[0];
        const ligne = evenement.target.closest('[data-taille-ongles-target="ligne"]');
        ligne.querySelector('select').value = choix[0];
        this.dessinerLigne(ligne);
        this.apresChangement();
    }

    dessinerTout() {
        this.ligneTargets.forEach((ligne) => this.dessinerLigne(ligne));
        this.echelleTargets.forEach((regle) => this.dessinerRegle(regle));
    }

    dessinerLigne(ligne) {
        const valeur = ligne.querySelector('select').value;
        const largeur = Number(this.taillesValue[valeur]);
        const dessin = ligne.querySelector('[data-taille-ongles-target="dessin"]');
        const legende = ligne.querySelector('[data-legende]');
        if (!largeur) {
            dessin.replaceChildren();
            legende.textContent = 'Choisissez une taille';

            return;
        }
        dessin.replaceChildren(ongleEchelleReelle(largeur, this.pxParMm));
        legende.textContent = `Taille ${valeur} · ${largeur.toLocaleString('fr-FR')} mm`;
    }

    /** Petite règle graduée (2 cm) pour vérifier l'échelle à l'œil. */
    dessinerRegle(regle) {
        regle.style.width = `${20 * this.pxParMm}px`;
    }
}
