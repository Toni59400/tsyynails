/*
 * Rendu des press-on et des mains virtuelles, en SVG, partagé par le créateur, le récapitulatif,
 * la page de suivi et l'admin.
 *
 * Toutes les mesures sont en millimètres : un ongle de taille 14,5 mm est dessiné 14,5 unités de large,
 * les proportions sont donc réelles. (L'échelle réelle à l'écran, elle, est gérée par le guide des tailles.)
 *
 * Sécurité (CSP stricte) : uniquement des éléments créés avec createElementNS et des attributs SVG,
 * jamais d'innerHTML ni d'attribut style. Les couleurs et images viennent du serveur (options de l'admin).
 */

const SVG = 'http://www.w3.org/2000/svg';

/** Proportions de l'ongle naturel : longueur de la plaque ≈ 1,05 × sa largeur. */
const PLAQUE = 1.05;
const BASE = -0.15;

let compteur = 0;

function el(nom, attributs = {}, enfants = []) {
    const element = document.createElementNS(SVG, nom);
    for (const [cle, valeur] of Object.entries(attributs)) {
        if (valeur !== null && valeur !== undefined) {
            element.setAttribute(cle, String(valeur));
        }
    }
    enfants.forEach((enfant) => enfant && element.appendChild(enfant));

    return element;
}

const arrondi = (n) => Math.round(n * 100) / 100;

/**
 * Contour d'un ongle, cuticule en (0, 0), pointe vers le haut (y négatifs).
 * @param {string} forme  carre | squoval | rond | amande | ballerine | stiletto
 * @param {number} w      largeur en mm
 * @param {number} libre  longueur qui dépasse du doigt, en mm
 */
export function cheminOngle(forme, w, libre) {
    const h = w / 2;
    const b = arrondi(BASE * w);
    const T = arrondi(PLAQUE * w + Math.max(0.5, libre));
    const p = (x, y) => `${arrondi(x)} ${arrondi(y)}`;
    let d = `M ${p(-h, b)} Q ${p(0, 0.12 * w)} ${p(h, b)} `;

    switch (forme) {
        case 'carre':
        case 'squoval': {
            const r = (forme === 'carre' ? 0.08 : 0.3) * w;
            d += `L ${p(h, -T + r)} Q ${p(h, -T)} ${p(h - r, -T)} L ${p(-h + r, -T)} Q ${p(-h, -T)} ${p(-h, -T + r)} Z`;
            break;
        }
        case 'amande':
            d += `L ${p(h, -T * 0.62)} C ${p(h, -T * 0.86)} ${p(0.16 * w, -T)} ${p(0, -T)} C ${p(-0.16 * w, -T)} ${p(-h, -T * 0.86)} ${p(-h, -T * 0.62)} Z`;
            break;
        case 'stiletto':
            d += `L ${p(h, -T * 0.5)} C ${p(h, -T * 0.72)} ${p(0.06 * w, -T * 0.9)} ${p(0, -T)} C ${p(-0.06 * w, -T * 0.9)} ${p(-h, -T * 0.72)} ${p(-h, -T * 0.5)} Z`;
            break;
        case 'ballerine': {
            const t = 0.24 * w;
            const r = 0.05 * w;
            d += `L ${p(h, -T * 0.55)} C ${p(h, -T * 0.76)} ${p(t, -T * 0.86)} ${p(t, -T + r)} Q ${p(t, -T)} ${p(t - r, -T)} `
                + `L ${p(-t + r, -T)} Q ${p(-t, -T)} ${p(-t, -T + r)} C ${p(-t, -T * 0.86)} ${p(-h, -T * 0.76)} ${p(-h, -T * 0.55)} Z`;
            break;
        }
        default: // rond
            d += `L ${p(h, -T + h)} A ${arrondi(h)} ${arrondi(h)} 0 0 0 ${p(-h, -T + h)} Z`;
    }

    return d;
}

/** Couleur lisible sur un fond donné (motif sans seconde couleur). */
function contraste(hex) {
    const n = parseInt((hex || '#ffffff').slice(1), 16);
    const luminance = (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;

    return luminance > 0.6 ? '#3b3230' : '#ffffff';
}

/** Générateur pseudo-aléatoire stable (mêmes paillettes à chaque affichage d'un même ongle). */
function hasard(graine) {
    let s = 0;
    for (const c of graine) {
        s = (s * 31 + c.charCodeAt(0)) >>> 0;
    }

    return () => {
        s = (s * 1664525 + 1013904223) >>> 0;

        return s / 4294967296;
    };
}

function motifIntegre(code, id, w, couleur) {
    const taille = arrondi(w * 0.36);
    const motif = el('pattern', { id, patternUnits: 'userSpaceOnUse', width: taille, height: taille });
    const m = taille / 2;
    switch (code) {
        case 'pois':
            motif.appendChild(el('circle', { cx: m, cy: m, r: arrondi(taille * 0.18), fill: couleur }));
            break;
        case 'coeurs': {
            const s = taille * 0.28;
            motif.appendChild(el('path', {
                fill: couleur,
                d: `M ${arrondi(m)} ${arrondi(m + s)} C ${arrondi(m - 1.6 * s)} ${arrondi(m)} ${arrondi(m - s)} ${arrondi(m - 1.2 * s)} ${arrondi(m)} ${arrondi(m - 0.4 * s)} `
                    + `C ${arrondi(m + s)} ${arrondi(m - 1.2 * s)} ${arrondi(m + 1.6 * s)} ${arrondi(m)} ${arrondi(m)} ${arrondi(m + s)} Z`,
            }));
            break;
        }
        case 'etoiles': {
            const points = [];
            for (let i = 0; i < 10; i++) {
                const r = (i % 2 ? 0.14 : 0.34) * taille;
                const a = (Math.PI / 5) * i - Math.PI / 2;
                points.push(`${arrondi(m + r * Math.cos(a))},${arrondi(m + r * Math.sin(a))}`);
            }
            motif.appendChild(el('polygon', { points: points.join(' '), fill: couleur }));
            break;
        }
        case 'rayures':
            motif.setAttribute('patternTransform', 'rotate(35)');
            motif.appendChild(el('rect', { x: 0, y: 0, width: arrondi(taille * 0.3), height: taille, fill: couleur }));
            break;
        case 'fleurs':
            for (let i = 0; i < 5; i++) {
                const a = (2 * Math.PI / 5) * i;
                motif.appendChild(el('circle', { cx: arrondi(m + taille * 0.16 * Math.cos(a)), cy: arrondi(m + taille * 0.16 * Math.sin(a)), r: arrondi(taille * 0.12), fill: couleur }));
            }
            motif.appendChild(el('circle', { cx: m, cy: m, r: arrondi(taille * 0.08), fill: '#e2c79a' }));
            break;
        default:
            return null;
    }

    return motif;
}

/**
 * Un ongle complet (dégradé, nail art, motif, finition), cuticule en (0, 0).
 * @param {object} ongle  { largeur, forme:{code}, longueur:{mm}, couleur:{hex}, nailArt:{code}, couleur2:{hex}?, motif:{code?|image?}?, finition:{code} }
 * @param {string} graine identifiant stable (doigt) pour les paillettes
 */
export function dessinerOngle(ongle, graine = 'ongle') {
    const w = Number(ongle.largeur) || 12;
    const libre = Number(ongle.longueur?.mm ?? 5);
    const T = PLAQUE * w + Math.max(0.5, libre);
    const forme = ongle.forme?.code || 'rond';
    const couleur = ongle.couleur?.hex || '#e8c4c0';
    const couleur2 = ongle.couleur2?.hex || '#ffffff';
    const art = ongle.nailArt?.code || 'uni';
    const finition = ongle.finition?.code || 'brillant';
    const id = `po${++compteur}`;
    const d = cheminOngle(forme, w, libre);
    const h = w / 2;
    const libreDebut = -PLAQUE * w;

    const defs = el('defs', {}, [el('clipPath', { id: `${id}-clip` }, [el('path', { d })])]);
    const calques = [];

    // 1. Fond : uni, ou dégradé (baby boomer, dégradé).
    let fond = couleur;
    if (art === 'baby_boomer' || art === 'degrade') {
        const [debut, fin] = art === 'baby_boomer' ? [0.3, 0.92] : [0.12, 0.95];
        defs.appendChild(el('linearGradient', { id: `${id}-deg`, gradientUnits: 'userSpaceOnUse', x1: 0, y1: 0, x2: 0, y2: arrondi(-T) }, [
            el('stop', { offset: debut, 'stop-color': couleur }),
            el('stop', { offset: fin, 'stop-color': couleur2 }),
        ]));
        fond = `url(#${id}-deg)`;
    }
    calques.push(el('rect', { x: arrondi(-h - 1), y: arrondi(-T - 1), width: arrondi(w + 2), height: arrondi(T + 2), fill: fond }));

    // 2. Nail art : french (pointe et ligne du sourire) ou french inversée (lunule).
    if (art === 'french') {
        const s = libreDebut + 0.08 * w;
        calques.push(el('path', {
            fill: couleur2,
            d: `M ${arrondi(-h - 1)} ${arrondi(s + 0.24 * w)} Q 0 ${arrondi(s - 0.26 * w)} ${arrondi(h + 1)} ${arrondi(s + 0.24 * w)} L ${arrondi(h + 1)} ${arrondi(-T - 1)} L ${arrondi(-h - 1)} ${arrondi(-T - 1)} Z`,
        }));
    } else if (art === 'french_inversee') {
        calques.push(el('ellipse', { cx: 0, cy: arrondi(0.05 * w), rx: arrondi(0.46 * w), ry: arrondi(0.36 * w), fill: couleur2 }));
    }

    // 3. Motif : dessin intégré ou image importée par l'admin, répété sur l'ongle.
    if (ongle.motif) {
        const couleurMotif = ongle.couleur2?.hex || contraste(couleur);
        if (ongle.motif.image) {
            const c = arrondi(w * 0.6);
            defs.appendChild(el('pattern', { id: `${id}-motif`, patternUnits: 'userSpaceOnUse', width: c, height: c, x: arrondi(-c / 2), y: 0 }, [
                el('image', { href: ongle.motif.image, width: c, height: c, preserveAspectRatio: 'xMidYMid meet' }),
            ]));
            calques.push(el('rect', { x: arrondi(-h - 1), y: arrondi(-T - 1), width: arrondi(w + 2), height: arrondi(T + 2), fill: `url(#${id}-motif)` }));
        } else if (ongle.motif.code === 'marbre') {
            const alea = hasard(`${graine}m`);
            for (let i = 0; i < 4; i++) {
                const x0 = (alea() - 0.5) * w;
                calques.push(el('path', {
                    d: `M ${arrondi(x0)} 2 C ${arrondi(x0 + w * (alea() - 0.5))} ${arrondi(-T * 0.3)} ${arrondi(x0 - w * (alea() - 0.5))} ${arrondi(-T * 0.6)} ${arrondi((alea() - 0.5) * w)} ${arrondi(-T - 2)}`,
                    fill: 'none', stroke: couleurMotif, 'stroke-width': arrondi(0.25 + alea() * 0.5), 'stroke-opacity': 0.75,
                }));
            }
        } else {
            const motif = motifIntegre(ongle.motif.code, `${id}-motif`, w, couleurMotif);
            if (motif) {
                defs.appendChild(motif);
                calques.push(el('rect', { x: arrondi(-h - 1), y: arrondi(-T - 1), width: arrondi(w + 2), height: arrondi(T + 2), fill: `url(#${id}-motif)` }));
            }
        }
    }

    // 4. Finition : reflet brillant, mat (aucun reflet), chrome (reflet métallique), paillettes.
    if (finition === 'chrome') {
        defs.appendChild(el('linearGradient', { id: `${id}-chrome`, x1: 0, y1: 0, x2: 1, y2: 0.3 }, [
            el('stop', { offset: 0, 'stop-color': '#ffffff', 'stop-opacity': 0.05 }),
            el('stop', { offset: 0.35, 'stop-color': '#ffffff', 'stop-opacity': 0.55 }),
            el('stop', { offset: 0.5, 'stop-color': '#ffffff', 'stop-opacity': 0.1 }),
            el('stop', { offset: 0.75, 'stop-color': '#ffffff', 'stop-opacity': 0.45 }),
            el('stop', { offset: 1, 'stop-color': '#000000', 'stop-opacity': 0.12 }),
        ]));
        calques.push(el('rect', { x: arrondi(-h - 1), y: arrondi(-T - 1), width: arrondi(w + 2), height: arrondi(T + 2), fill: `url(#${id}-chrome)` }));
    } else if (finition === 'paillettes') {
        const alea = hasard(graine);
        const nombre = Math.round(w * T * 0.35);
        for (let i = 0; i < nombre; i++) {
            calques.push(el('circle', {
                cx: arrondi((alea() - 0.5) * w), cy: arrondi(-alea() * T), r: arrondi(0.12 + alea() * 0.22),
                fill: alea() > 0.5 ? '#ffffff' : '#e2c79a', 'fill-opacity': arrondi(0.45 + alea() * 0.5),
            }));
        }
    }
    if (finition !== 'mat') {
        calques.push(el('ellipse', { cx: arrondi(-0.24 * w), cy: arrondi(-T * 0.52), rx: arrondi(0.07 * w), ry: arrondi(T * 0.3), fill: '#ffffff', 'fill-opacity': finition === 'chrome' ? 0.55 : 0.32 }));
    }

    return el('g', { class: 'ongle' }, [
        defs,
        el('g', { 'clip-path': `url(#${id}-clip)` }, calques),
        el('path', { d, fill: 'none', stroke: '#3b3230', 'stroke-opacity': 0.22, 'stroke-width': 0.3 }),
    ]);
}

/**
 * Position des doigts d'une main gauche vue de dessus (pouce à droite), en mm.
 * La main droite est son reflet. 1 = pouce … 5 = auriculaire.
 */
const DOIGTS = {
    5: { x: 21, y: 116, angle: -15, longueur: 50 },
    4: { x: 39, y: 103, angle: -5, longueur: 64 },
    3: { x: 58, y: 99, angle: 1, longueur: 70 },
    2: { x: 77, y: 103, angle: 7, longueur: 63 },
    1: { x: 97, y: 143, angle: 44, longueur: 52 },
};

const NOMS = { 1: 'Pouce', 2: 'Index', 3: 'Majeur', 4: 'Annulaire', 5: 'Auriculaire' };

export function nomDoigt(cle) {
    return `${NOMS[cle[1]]} ${cle[0] === 'g' ? 'gauche' : 'droit'}`;
}

function assombrir(hex, facteur) {
    const n = parseInt(hex.slice(1), 16);
    const c = (v) => Math.max(0, Math.round(v * facteur)).toString(16).padStart(2, '0');

    return `#${c(n >> 16)}${c((n >> 8) & 255)}${c(n & 255)}`;
}

function dessinerMain(cote, doigts, peau, options) {
    const ombre = assombrir(peau, 0.82);
    const groupe = el('g', { transform: cote === 'g' ? 'translate(2 6)' : 'translate(308 6) scale(-1 1)' });

    for (const numero of [5, 4, 3, 2, 1]) {
        const cle = `${cote}${numero}`;
        const position = DOIGTS[numero];
        const ongle = doigts[cle];
        const largeurOngle = Number(ongle?.largeur) || 12;
        const largeurDoigt = largeurOngle * 1.22 + 2.5;
        const doigt = el('g', { transform: `translate(${position.x} ${position.y}) rotate(${position.angle})` });

        doigt.appendChild(el('rect', {
            x: arrondi(-largeurDoigt / 2), y: -position.longueur, width: arrondi(largeurDoigt), height: position.longueur + 16,
            rx: arrondi(largeurDoigt / 2), fill: peau, stroke: ombre, 'stroke-width': 0.6,
        }));
        // Plis des articulations.
        doigt.appendChild(el('path', {
            d: `M ${arrondi(-largeurDoigt * 0.22)} ${arrondi(-position.longueur * 0.52)} q ${arrondi(largeurDoigt * 0.22)} 1.4 ${arrondi(largeurDoigt * 0.44)} 0`,
            fill: 'none', stroke: ombre, 'stroke-width': 0.5, 'stroke-linecap': 'round',
        }));

        if (ongle) {
            // Le bord libre de l'ongle commence au bout du doigt.
            const cuticule = -position.longueur + 1.5 + PLAQUE * largeurOngle;
            const zone = el('g', {
                transform: `translate(0 ${arrondi(cuticule)})${cote === 'd' ? ' scale(-1 1)' : ''}`,
                'data-doigt': cle,
                class: options.selection.includes(cle) ? 'ongle-zone ongle-zone--choisi' : 'ongle-zone',
            });
            if (options.interactif) {
                zone.setAttribute('role', 'button');
                zone.setAttribute('tabindex', '0');
                zone.setAttribute('aria-label', nomDoigt(cle));
                zone.setAttribute('aria-pressed', options.selection.includes(cle) ? 'true' : 'false');
            }
            zone.appendChild(dessinerOngle(ongle, cle));
            if (options.selection.includes(cle)) {
                zone.appendChild(el('path', {
                    d: cheminOngle(ongle.forme?.code || 'rond', largeurOngle, Number(ongle.longueur?.mm ?? 5)),
                    class: 'ongle-zone__contour', fill: 'none', 'stroke-width': 1.1, transform: 'translate(0 0) scale(1.12)',
                }));
            }
            doigt.appendChild(zone);
        }
        groupe.appendChild(doigt);
    }

    // Paume et poignet, par-dessus la base des doigts.
    groupe.appendChild(el('path', {
        d: 'M 12 122 C 12 106 25 97 40 96 L 80 97 C 95 99 103 114 105 132 L 106 160 C 106 180 92 192 72 194 L 40 194 C 22 192 12 180 12 162 Z',
        fill: peau,
    }));
    groupe.appendChild(el('path', { d: 'M 60 150 q 8 -6 18 -3', fill: 'none', stroke: ombre, 'stroke-width': 0.5, 'stroke-linecap': 'round' }));

    return groupe;
}

/**
 * Dessine les deux mains dans le conteneur (remplace son contenu).
 * @param {HTMLElement} conteneur
 * @param {{doigts: object, peau?: string, selection?: string[], interactif?: boolean}} options
 */
export function dessinerMains(conteneur, { doigts, peau = '#e9bf9f', selection = [], interactif = false }) {
    const svg = el('svg', {
        viewBox: '0 0 310 206', class: 'mains', focusable: 'false',
        ...(interactif ? {} : { 'aria-hidden': 'true' }),
    });
    svg.appendChild(dessinerMain('g', doigts, peau, { selection, interactif }));
    svg.appendChild(dessinerMain('d', doigts, peau, { selection, interactif }));
    conteneur.replaceChildren(svg);

    return svg;
}

/** Petit aperçu d'un seul ongle (boutons de choix des formes, nail arts…). */
export function vignetteOngle(ongle, graine) {
    const w = Number(ongle.largeur) || 12;
    const T = PLAQUE * w + Math.max(0.5, Number(ongle.longueur?.mm ?? 5));
    const marge = 1.5;
    const svg = el('svg', {
        viewBox: `${arrondi(-w / 2 - marge)} ${arrondi(-T - marge)} ${arrondi(w + 2 * marge)} ${arrondi(T + 0.2 * w + 2 * marge)}`,
        class: 'vignette-ongle', 'aria-hidden': 'true', focusable: 'false',
    });
    svg.appendChild(dessinerOngle(ongle, graine));

    return svg;
}

/**
 * Ongle à l'échelle réelle pour le guide des tailles : contour seul, largeur exacte en pixels.
 * @param {number} largeurMm
 * @param {number} pxParMm  échelle de l'écran (calibrée avec une carte bancaire)
 */
export function ongleEchelleReelle(largeurMm, pxParMm) {
    const libre = 3;
    const T = PLAQUE * largeurMm + libre;
    const marge = 1;
    const largeurTotale = largeurMm + 2 * marge;
    const hauteurTotale = T + 0.2 * largeurMm + 2 * marge;
    const svg = el('svg', {
        viewBox: `${arrondi(-largeurTotale / 2)} ${arrondi(-T - marge)} ${arrondi(largeurTotale)} ${arrondi(hauteurTotale)}`,
        width: arrondi(largeurTotale * pxParMm), height: arrondi(hauteurTotale * pxParMm),
        class: 'ongle-reel', 'aria-hidden': 'true', focusable: 'false',
    });
    svg.appendChild(el('path', { d: cheminOngle('rond', largeurMm, libre), class: 'ongle-reel__forme', 'stroke-width': 0.25 }));
    // Repères des deux bords : c'est la largeur qui compte.
    svg.appendChild(el('line', { x1: arrondi(-largeurMm / 2), x2: arrondi(-largeurMm / 2), y1: arrondi(-T - marge), y2: arrondi(0.2 * largeurMm + marge), class: 'ongle-reel__repere', 'stroke-width': 0.15 }));
    svg.appendChild(el('line', { x1: arrondi(largeurMm / 2), x2: arrondi(largeurMm / 2), y1: arrondi(-T - marge), y2: arrondi(0.2 * largeurMm + marge), class: 'ongle-reel__repere', 'stroke-width': 0.15 }));

    return svg;
}
