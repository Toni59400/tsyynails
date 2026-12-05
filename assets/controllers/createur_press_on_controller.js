import { Controller } from '@hotwired/stimulus';
import { dessinerMains, vignetteOngle, nomDoigt } from '../press_on/rendu.js';

/*
 * Créateur de press-on : mains virtuelles et palette de choix, en glisser-déposer.
 *
 * - Glisser un choix (couleur, forme, longueur, nail art, motif, finition) de la palette vers un ongle :
 *   il s'applique à cet ongle. Déposé sur « Main gauche », « Main droite » ou « Les 10 ongles » : à tout le groupe.
 * - Glisser un ongle sur un autre : copie tout son design.
 * - Sans glisser (et au clavier / lecteur d'écran) : toucher des ongles pour les sélectionner,
 *   puis toucher un choix l'applique aux ongles sélectionnés.
 *
 * Glisser-déposer en Pointer Events (souris, stylet, doigt) : sur écran tactile, il démarre après un appui
 * maintenu, pour laisser la page défiler normalement. L'état envoyé au serveur ne contient que des identifiants :
 * tout est revérifié côté serveur, prix compris.
 */
const TYPES = [
    { type: 'forme', cle: 'forme', titre: 'Forme' },
    { type: 'longueur', cle: 'longueur', titre: 'Longueur' },
    { type: 'couleur', cle: 'couleur', titre: 'Couleur' },
    { type: 'nail_art', cle: 'nailArt', titre: 'Nail art' },
    { type: 'couleur', cle: 'couleur2', titre: '2e couleur' },
    { type: 'motif', cle: 'motif', titre: 'Motif' },
    { type: 'finition', cle: 'finition', titre: 'Finition' },
];
const DOIGTS = ['g1', 'g2', 'g3', 'g4', 'g5', 'd1', 'd2', 'd3', 'd4', 'd5'];
const GROUPES = { tous: DOIGTS, gauche: DOIGTS.slice(0, 5), droite: DOIGTS.slice(5) };
const DELAI_APPUI_MS = 220;
const SEUIL_SOURIS_PX = 5;
const SEUIL_TACTILE_PX = 10;
const RAYON_AIMANT_PX = 48;

const euros = (centimes) => (centimes / 100).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' });

export default class extends Controller {
    static targets = ['mains', 'onglets', 'palette', 'groupes', 'puces', 'champ', 'total', 'detail', 'annuler', 'annonce', 'peaux'];
    static values = { catalogue: Object, tailles: Object, ongles: Object, peau: String, prixPack: Number };

    connect() {
        this.options = {};
        for (const [type, liste] of Object.entries(this.catalogueValue.options)) {
            for (const option of liste) {
                this.options[option.id] = { ...option, type };
            }
        }
        this.peau = this.peauValue || '2';
        this.ongles = this.etatInitial();
        this.selection = [...DOIGTS];
        this.historique = [];
        this.ongletActif = 'couleur';

        this.construireOnglets();
        this.construirePuces();
        this.construirePeaux();
        this.afficherPalette();
        this.rendre();

        this.surMouvement = this.mouvement.bind(this);
        this.surFin = this.fin.bind(this);
        this.surTouchMove = (e) => { if (this.glisse?.actif) e.preventDefault(); };
        document.addEventListener('touchmove', this.surTouchMove, { passive: false });
        this.element.addEventListener('pointerdown', this.debut.bind(this));
        this.element.addEventListener('keydown', this.clavier.bind(this));
        // Pas de menu contextuel (appui long) ni de glisser natif des images pendant un glisser-déposer.
        this.element.addEventListener('contextmenu', (e) => { if (e.target.closest('[data-glissable], [data-doigt]')) e.preventDefault(); });
        this.element.addEventListener('dragstart', (e) => e.preventDefault());
    }

    disconnect() {
        document.removeEventListener('touchmove', this.surTouchMove);
        this.arreterGlisse();
    }

    // --- État ---------------------------------------------------------------------------------

    etatInitial() {
        const premiers = {};
        for (const { type, cle } of TYPES) {
            const liste = this.catalogueValue.options[type] || [];
            if (cle === 'couleur2') {
                // Seconde couleur par défaut : la plus claire (blanc de la french).
                premiers.couleur2 = [...liste].sort((a, b) => clarte(b.hex) - clarte(a.hex))[0]?.id ?? null;
            } else {
                premiers[cle] = type === 'motif' ? null : (liste[0]?.id ?? null);
            }
        }

        const etat = {};
        for (const doigt of DOIGTS) {
            const enregistre = this.onglesValue?.[doigt] || {};
            etat[doigt] = { ...premiers };
            for (const cle of Object.keys(premiers)) {
                const id = enregistre[cle];
                if (id === null && (cle === 'motif' || cle === 'couleur2')) {
                    etat[doigt][cle] = null;
                } else if (id && this.options[id]) {
                    etat[doigt][cle] = Number(id);
                }
            }
        }

        return etat;
    }

    memoriser() {
        this.historique.push(JSON.stringify(this.ongles));
        if (this.historique.length > 40) {
            this.historique.shift();
        }
    }

    annuler() {
        const precedent = this.historique.pop();
        if (precedent) {
            this.ongles = JSON.parse(precedent);
            this.rendre();
            this.annoncer('Dernière modification annulée.');
        }
    }

    appliquer(cle, id, doigts) {
        this.memoriser();
        for (const doigt of doigts) {
            this.ongles[doigt][cle] = id;
        }
        this.rendre();
        const option = id ? this.options[id] : null;
        const titre = TYPES.find((t) => t.cle === cle)?.titre ?? cle;
        this.annoncer(`${titre} ${option ? `« ${option.nom} »` : 'retiré'} : ${doigts.length === 10 ? 'les 10 ongles' : doigts.map(nomDoigt).join(', ')}.`);
    }

    copier(source, cibles) {
        this.memoriser();
        for (const doigt of cibles) {
            if (doigt !== source) {
                this.ongles[doigt] = { ...this.ongles[source] };
            }
        }
        this.rendre();
        this.annoncer(`Design du ${nomDoigt(source).toLowerCase()} copié.`);
    }

    // --- Affichage ----------------------------------------------------------------------------

    donneesRendu() {
        const doigts = {};
        for (const doigt of DOIGTS) {
            const choix = this.ongles[doigt];
            const rendu = { largeur: Number(this.catalogueValue.tailles[this.taillesValue[doigt]]) || 12 };
            for (const { cle } of TYPES) {
                rendu[cle] = choix[cle] ? this.options[choix[cle]] : null;
            }
            doigts[doigt] = rendu;
        }

        return doigts;
    }

    rendre() {
        dessinerMains(this.mainsTarget, {
            doigts: this.donneesRendu(),
            peau: this.catalogueValue.peaux[this.peau] || '#e9bf9f',
            selection: this.selection,
            interactif: true,
        });
        this.champTarget.value = JSON.stringify({ ongles: this.ongles, peau: this.peau });
        this.majPrix();
        this.majPuces();
        this.majPalette();
        this.annulerTarget.disabled = this.historique.length === 0;
    }

    majPrix() {
        let supplements = 0;
        for (const doigt of DOIGTS) {
            for (const { cle } of TYPES) {
                const id = this.ongles[doigt][cle];
                if (id && cle !== 'couleur2') {
                    supplements += this.options[id]?.supplement ?? 0;
                }
            }
        }
        this.totalTarget.textContent = euros(this.prixPackValue + supplements);
        this.detailTarget.textContent = supplements > 0 ? `dont ${euros(supplements)} d'options` : 'options comprises';
    }

    construireOnglets() {
        this.ongletsTarget.replaceChildren(...TYPES.map(({ cle, titre }) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'createur__onglet';
            bouton.setAttribute('role', 'tab');
            bouton.id = `onglet-${cle}`;
            bouton.dataset.cle = cle;
            bouton.textContent = titre;
            bouton.addEventListener('click', () => { this.ongletActif = cle; this.afficherPalette(); });

            return bouton;
        }));
    }

    afficherPalette() {
        const { type, cle } = TYPES.find((t) => t.cle === this.ongletActif);
        this.ongletsTarget.querySelectorAll('[role="tab"]').forEach((onglet) => {
            const actif = onglet.dataset.cle === cle;
            onglet.setAttribute('aria-selected', actif ? 'true' : 'false');
            onglet.tabIndex = actif ? 0 : -1;
        });
        this.paletteTarget.setAttribute('aria-labelledby', `onglet-${cle}`);

        const liste = [...(this.catalogueValue.options[type] || [])];
        const boutons = liste.map((option) => this.boutonChoix(cle, option));
        if (cle === 'motif' || cle === 'couleur2') {
            boutons.unshift(this.boutonChoix(cle, null));
        }
        this.paletteTarget.replaceChildren(...boutons);
        this.majPalette();
    }

    boutonChoix(cle, option) {
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.className = 'choix';
        bouton.dataset.glissable = '';
        bouton.dataset.cle = cle;
        bouton.dataset.id = option ? String(option.id) : '';

        const visuel = document.createElement('span');
        visuel.className = 'choix__visuel';
        if (!option) {
            visuel.classList.add('choix__visuel--aucun');
        } else if (option.type === 'couleur') {
            visuel.classList.add('choix__visuel--couleur');
            visuel.style.backgroundColor = option.hex;
        } else {
            visuel.appendChild(vignetteOngle(this.ongleExemple(cle, option), `${cle}${option.id}`));
        }

        const nom = document.createElement('span');
        nom.className = 'choix__nom';
        nom.textContent = option ? option.nom : (cle === 'motif' ? 'Sans motif' : 'Aucune');
        bouton.append(visuel, nom);
        if (option?.supplement > 0) {
            const prix = document.createElement('span');
            prix.className = 'choix__prix';
            prix.textContent = `+${euros(option.supplement)}/ongle`;
            bouton.appendChild(prix);
        }
        bouton.addEventListener('click', () => {
            if (this.glisseTermine) {
                this.glisseTermine = false;

                return;
            }
            if (this.selection.length === 0) {
                this.annoncer('Sélectionnez d\'abord un ou plusieurs ongles, ou glissez ce choix sur un ongle.');

                return;
            }
            this.appliquer(cle, option ? option.id : null, this.selection);
        });

        return bouton;
    }

    /** Vignette d'un choix : l'ongle de référence (majeur gauche) avec ce choix appliqué. */
    ongleExemple(cle, option) {
        const base = this.donneesRendu().g3;

        return { ...base, largeur: 12, [cle]: option };
    }

    majPalette() {
        // Choix commun à tous les ongles sélectionnés : indiqué comme actif.
        const valeurs = new Set(this.selection.map((doigt) => String(this.ongles[doigt][this.ongletActif] ?? '')));
        const commun = valeurs.size === 1 ? [...valeurs][0] : null;
        this.paletteTarget.querySelectorAll('.choix').forEach((bouton) => {
            bouton.setAttribute('aria-pressed', commun !== null && bouton.dataset.id === commun ? 'true' : 'false');
        });
    }

    construirePuces() {
        this.groupesTarget.replaceChildren(...Object.entries({ tous: 'Les 10 ongles', gauche: 'Main gauche', droite: 'Main droite' }).map(([groupe, libelle]) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'puce puce--groupe';
            bouton.dataset.groupe = groupe;
            bouton.textContent = libelle;
            bouton.addEventListener('click', () => {
                const doigts = GROUPES[groupe];
                const dejaTout = doigts.every((d) => this.selection.includes(d)) && this.selection.length === doigts.length;
                this.selection = dejaTout ? [] : [...doigts];
                this.rendre();
            });

            return bouton;
        }));
        this.pucesTarget.replaceChildren(...DOIGTS.map((doigt) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'puce';
            bouton.dataset.doigtPuce = doigt;
            bouton.textContent = nomDoigt(doigt);
            bouton.addEventListener('click', () => this.basculerSelection(doigt));

            return bouton;
        }));
    }

    majPuces() {
        this.pucesTarget.querySelectorAll('[data-doigt-puce]').forEach((puce) => {
            puce.setAttribute('aria-pressed', this.selection.includes(puce.dataset.doigtPuce) ? 'true' : 'false');
        });
        this.groupesTarget.querySelectorAll('[data-groupe]').forEach((puce) => {
            const doigts = GROUPES[puce.dataset.groupe];
            puce.setAttribute('aria-pressed', doigts.length === this.selection.length && doigts.every((d) => this.selection.includes(d)) ? 'true' : 'false');
        });
    }

    construirePeaux() {
        this.peauxTarget.replaceChildren(...Object.entries(this.catalogueValue.peaux).map(([cle, hex], index) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'peau';
            bouton.style.backgroundColor = hex;
            bouton.setAttribute('aria-label', `Teinte de peau ${index + 1}`);
            bouton.addEventListener('click', () => {
                this.peau = cle;
                this.peauxTarget.querySelectorAll('.peau').forEach((b) => b.setAttribute('aria-pressed', b === bouton ? 'true' : 'false'));
                this.rendre();
            });
            bouton.setAttribute('aria-pressed', cle === this.peau ? 'true' : 'false');

            return bouton;
        }));
    }

    basculerSelection(doigt) {
        this.selection = this.selection.includes(doigt) ? this.selection.filter((d) => d !== doigt) : [...this.selection, doigt];
        this.rendre();
        this.annoncer(`${nomDoigt(doigt)} ${this.selection.includes(doigt) ? 'sélectionné' : 'désélectionné'}. ${this.selection.length} ongle(s) sélectionné(s).`);
    }

    clavier(evenement) {
        const zone = evenement.target.closest?.('[data-doigt]');
        if (zone && (evenement.key === 'Enter' || evenement.key === ' ')) {
            evenement.preventDefault();
            this.basculerSelection(zone.dataset.doigt);
            this.mainsTarget.querySelector(`[data-doigt="${zone.dataset.doigt}"]`)?.focus();
        }
        // Onglets : flèches gauche / droite (motif ARIA des onglets).
        const onglet = evenement.target.closest?.('[role="tab"]');
        if (onglet && (evenement.key === 'ArrowRight' || evenement.key === 'ArrowLeft')) {
            const index = TYPES.findIndex((t) => t.cle === onglet.dataset.cle);
            const suivant = TYPES[(index + (evenement.key === 'ArrowRight' ? 1 : TYPES.length - 1)) % TYPES.length];
            this.ongletActif = suivant.cle;
            this.afficherPalette();
            this.ongletsTarget.querySelector(`[data-cle="${suivant.cle}"]`)?.focus();
        }
    }

    annoncer(message) {
        this.annonceTarget.textContent = message;
    }

    // --- Glisser-déposer ----------------------------------------------------------------------

    debut(evenement) {
        if (evenement.button > 0) {
            return;
        }
        const choix = evenement.target.closest('[data-glissable]');
        const ongle = choix ? null : evenement.target.closest('[data-doigt]');
        if (!choix && !ongle) {
            return;
        }

        this.glisse = {
            source: choix ? { cle: choix.dataset.cle, id: choix.dataset.id ? Number(choix.dataset.id) : null, element: choix } : { doigt: ongle.dataset.doigt, element: ongle },
            x: evenement.clientX,
            y: evenement.clientY,
            pointeur: evenement.pointerId,
            tactile: evenement.pointerType === 'touch',
            actif: false,
            cible: null,
        };
        if (this.glisse.tactile) {
            // Appui maintenu sans bouger : le glisser commence ; sinon la page défile normalement.
            this.glisse.minuteur = window.setTimeout(() => this.demarrer(), DELAI_APPUI_MS);
        }
        document.addEventListener('pointermove', this.surMouvement);
        document.addEventListener('pointerup', this.surFin);
        document.addEventListener('pointercancel', this.surFin);
    }

    demarrer() {
        const g = this.glisse;
        if (!g || g.actif) {
            return;
        }
        g.actif = true;
        navigator.vibrate?.(12);
        g.fantome = this.creerFantome(g.source);
        document.body.appendChild(g.fantome);
        this.element.classList.add('createur--glisse');
        this.placerFantome(g.x, g.y);
    }

    mouvement(evenement) {
        const g = this.glisse;
        if (!g || evenement.pointerId !== g.pointeur) {
            return;
        }
        const distance = Math.hypot(evenement.clientX - g.x, evenement.clientY - g.y);
        if (!g.actif) {
            if (g.tactile) {
                // Le doigt bouge avant la fin de l'appui : c'est un défilement, pas un glisser.
                if (distance > SEUIL_TACTILE_PX) {
                    this.arreterGlisse();
                }

                return;
            }
            if (distance < SEUIL_SOURIS_PX) {
                return;
            }
            this.demarrer();
        }
        evenement.preventDefault();
        g.x = evenement.clientX;
        g.y = evenement.clientY;
        this.placerFantome(g.x, g.y);
        this.survoler(this.cibleSous(g.x, g.y));
    }

    fin(evenement) {
        const g = this.glisse;
        if (!g || evenement.pointerId !== g.pointeur) {
            return;
        }
        if (g.actif && evenement.type === 'pointerup') {
            const cible = this.cibleSous(evenement.clientX, evenement.clientY);
            this.deposer(g.source, cible);
            // Le « click » qui suit un glisser ne doit pas appliquer le choix une seconde fois.
            this.glisseTermine = Boolean(g.source.cle);
            window.setTimeout(() => { this.glisseTermine = false; }, 400);
        } else if (!g.actif && g.source.doigt && evenement.type === 'pointerup') {
            this.basculerSelection(g.source.doigt);
        }
        this.arreterGlisse();
    }

    arreterGlisse() {
        if (!this.glisse) {
            return;
        }
        window.clearTimeout(this.glisse.minuteur);
        this.glisse.fantome?.remove();
        this.survoler(null);
        this.element.classList.remove('createur--glisse');
        document.removeEventListener('pointermove', this.surMouvement);
        document.removeEventListener('pointerup', this.surFin);
        document.removeEventListener('pointercancel', this.surFin);
        this.glisse = null;
    }

    deposer(source, cible) {
        if (!cible) {
            this.annoncer('Déposez le choix sur un ongle, ou sur « Main gauche », « Main droite » ou « Les 10 ongles ».');

            return;
        }
        const doigts = cible.groupe ? GROUPES[cible.groupe] : [cible.doigt];
        if (source.doigt) {
            this.copier(source.doigt, doigts);
        } else {
            this.appliquer(source.cle, source.id, doigts);
        }
    }

    /** Ongle (ou groupe) sous le pointeur ; à défaut, l'ongle le plus proche dans un petit rayon (« aimant »). */
    cibleSous(x, y) {
        const element = document.elementFromPoint(x, y);
        const groupe = element?.closest?.('[data-groupe]');
        if (groupe) {
            return { groupe: groupe.dataset.groupe, element: groupe };
        }
        const puce = element?.closest?.('[data-doigt-puce]');
        if (puce) {
            return { doigt: puce.dataset.doigtPuce, element: puce };
        }
        const zone = element?.closest?.('[data-doigt]');
        if (zone) {
            return { doigt: zone.dataset.doigt, element: zone };
        }

        let meilleure = null;
        this.mainsTarget.querySelectorAll('[data-doigt]').forEach((candidat) => {
            const r = candidat.getBoundingClientRect();
            const distance = Math.hypot(x - (r.left + r.width / 2), y - (r.top + r.height / 2));
            if (distance < RAYON_AIMANT_PX + Math.max(r.width, r.height) / 2 && (!meilleure || distance < meilleure.distance)) {
                meilleure = { doigt: candidat.dataset.doigt, element: candidat, distance };
            }
        });

        return meilleure;
    }

    survoler(cible) {
        if (this.survol?.element === cible?.element) {
            return;
        }
        this.survol?.element.classList.remove('cible-depot');
        this.survol = cible;
        cible?.element.classList.add('cible-depot');
    }

    creerFantome(source) {
        const fantome = document.createElement('div');
        fantome.className = 'fantome-glisse';
        fantome.setAttribute('aria-hidden', 'true');
        if (source.doigt) {
            fantome.appendChild(vignetteOngle(this.donneesRendu()[source.doigt], `f${source.doigt}`));
        } else {
            fantome.appendChild(source.element.querySelector('.choix__visuel').cloneNode(true));
        }

        return fantome;
    }

    placerFantome(x, y) {
        // Au-dessus du doigt, pour rester visible sur écran tactile.
        const decalage = this.glisse?.tactile ? 56 : 18;
        this.glisse.fantome.style.transform = `translate(${x - 22}px, ${y - 22 - decalage}px)`;
    }
}

function clarte(hex) {
    const n = parseInt((hex || '#000000').slice(1), 16);

    return (n >> 16) + ((n >> 8) & 255) + (n & 255);
}
