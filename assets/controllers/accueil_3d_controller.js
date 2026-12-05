import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */

/*
 * En-tête 3D de l'accueil :
 * - pause du mur de réalisations quand l'en-tête n'est plus visible (aucune animation ne tourne pour rien) ;
 * - sur ordinateur, léger suivi de la souris : le mur s'incline, la photo pivote et son reflet glisse.
 * Rien ne bouge si l'utilisatrice réduit les animations ; un seul calcul par image (requestAnimationFrame).
 */
export default class extends Controller {
    static targets = ['fond', 'vitrine'];

    connect() {
        if (this.hasFondTarget && 'IntersectionObserver' in window) {
            this.observateur = new IntersectionObserver(([entree]) => {
                this.fondTarget.classList.toggle('fond3d--pause', !entree.isIntersecting);
            });
            this.observateur.observe(this.fondTarget);
        }

        const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const souris = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        if (reduit || !souris) {
            return;
        }

        this.image = 0;
        this.suivre = (evenement) => {
            if (this.image) {
                return;
            }
            this.image = requestAnimationFrame(() => {
                this.image = 0;
                this.incliner(evenement.clientX, evenement.clientY);
            });
        };
        this.relacher = () => this.remettre();
        this.element.addEventListener('pointermove', this.suivre);
        this.element.addEventListener('pointerleave', this.relacher);
    }

    disconnect() {
        this.observateur?.disconnect();
        if (this.suivre) {
            this.element.removeEventListener('pointermove', this.suivre);
            this.element.removeEventListener('pointerleave', this.relacher);
        }
        if (this.image) {
            cancelAnimationFrame(this.image);
        }
    }

    incliner(clientX, clientY) {
        if (this.hasFondTarget) {
            const zone = this.element.getBoundingClientRect();
            const x = (clientX - zone.left) / zone.width - 0.5;
            const y = (clientY - zone.top) / zone.height - 0.5;
            this.fondTarget.style.setProperty('--incl-x', `${(-y * 6).toFixed(2)}deg`);
            this.fondTarget.style.setProperty('--incl-y', `${(x * 6).toFixed(2)}deg`);
        }
        if (this.hasVitrineTarget) {
            const cadre = this.vitrineTarget.getBoundingClientRect();
            const x = Math.max(-1, Math.min(1, ((clientX - cadre.left) / cadre.width) * 2 - 1));
            const y = Math.max(-1, Math.min(1, ((clientY - cadre.top) / cadre.height) * 2 - 1));
            this.vitrineTarget.style.setProperty('--ry', `${(x * 9).toFixed(2)}deg`);
            this.vitrineTarget.style.setProperty('--rx', `${(-y * 7).toFixed(2)}deg`);
            this.vitrineTarget.style.setProperty('--gx', `${(50 + x * 40).toFixed(1)}%`);
            this.vitrineTarget.style.setProperty('--gy', `${(40 + y * 40).toFixed(1)}%`);
        }
    }

    remettre() {
        if (this.hasFondTarget) {
            this.fondTarget.style.setProperty('--incl-x', '0deg');
            this.fondTarget.style.setProperty('--incl-y', '0deg');
        }
        if (this.hasVitrineTarget) {
            ['--rx', '--ry'].forEach((propriete) => this.vitrineTarget.style.setProperty(propriete, '0deg'));
            this.vitrineTarget.style.setProperty('--gx', '30%');
            this.vitrineTarget.style.setProperty('--gy', '20%');
        }
    }
}
