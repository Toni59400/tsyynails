import { Controller } from '@hotwired/stimulus';

/*
 * Récapitulatif de commande : affiche les champs du mode de livraison choisi (adresse, point relais)
 * et met à jour le total affiché. Le montant payé est toujours recalculé par le serveur.
 */
const euros = (centimes) => (centimes / 100).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' });

export default class extends Controller {
    static targets = ['bloc', 'pads', 'kits', 'livraison', 'total', 'lignePads', 'ligneKits', 'montantPads', 'montantKits', 'libelleLivraison'];
    static values = { base: Number, pads: Number, kits: Number, livraisons: Object, franco: Number };

    connect() {
        this.recalculer();
    }

    recalculer() {
        const mode = this.element.querySelector('input[name$="[modeLivraison]"]:checked')?.value;
        this.blocTargets.forEach((bloc) => {
            const visible = bloc.dataset.mode === mode;
            bloc.hidden = !visible;
            // Champs masqués : non envoyés à la validation du navigateur.
            bloc.querySelectorAll('input').forEach((champ) => { champ.disabled = !visible && champ.type !== 'hidden'; });
        });

        const pads = Math.max(0, parseInt(this.padsTarget.value, 10) || 0);
        const kits = Math.max(0, parseInt(this.kitsTarget.value, 10) || 0);
        const articles = this.baseValue + pads * this.padsValue + kits * this.kitsValue;
        let livraison = mode ? Number(this.livraisonsValue[mode] ?? 0) : 0;
        const offerte = mode !== 'retrait_salon' && this.francoValue > 0 && articles >= this.francoValue && livraison > 0;
        if (offerte) {
            livraison = 0;
        }

        this.lignePadsTarget.hidden = pads === 0;
        this.ligneKitsTarget.hidden = kits === 0;
        this.montantPadsTarget.textContent = `${pads} × ${euros(this.padsValue)}`;
        this.montantKitsTarget.textContent = `${kits} × ${euros(this.kitsValue)}`;
        this.livraisonTarget.textContent = offerte ? 'offerte' : (livraison === 0 ? 'gratuit' : euros(livraison));
        this.totalTarget.textContent = euros(articles + livraison);
    }
}
