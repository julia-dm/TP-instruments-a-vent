import { Controller } from '@hotwired/stimulus';

/*
 * Bascule entre thème clair et thème sombre.
 * - L'attribut data-theme est posé sur <html> (d'abord par le script de <head>, pour éviter le flash).
 * - Le choix explicite est conservé dans localStorage (clé « theme »).
 * - Sans choix enregistré, le thème suit prefers-color-scheme, y compris s'il change en cours de visite.
 */
export default class extends Controller {
    static targets = ['bouton'];

    connect() {
        this.mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        this.suivreSysteme = () => {
            if (null === this.choixEnregistre()) {
                this.appliquer(this.mediaQuery.matches ? 'dark' : 'light');
            }
        };
        this.mediaQuery.addEventListener('change', this.suivreSysteme);
        this.synchroniser();
    }

    disconnect() {
        this.mediaQuery.removeEventListener('change', this.suivreSysteme);
    }

    basculer() {
        const suivant = 'dark' === this.themeCourant() ? 'light' : 'dark';
        try {
            window.localStorage.setItem('theme', suivant);
        } catch (e) {
            // Stockage indisponible (navigation privée stricte) : le thème vaut pour la page courante seulement.
        }
        this.appliquer(suivant);
    }

    themeCourant() {
        return 'dark' === document.documentElement.dataset.theme ? 'dark' : 'light';
    }

    choixEnregistre() {
        try {
            const valeur = window.localStorage.getItem('theme');
            return 'dark' === valeur || 'light' === valeur ? valeur : null;
        } catch (e) {
            return null;
        }
    }

    appliquer(theme) {
        document.documentElement.dataset.theme = theme;
        this.synchroniser();
    }

    // Aligne l'état et le libellé accessibles du bouton sur le thème affiché.
    synchroniser() {
        const sombre = 'dark' === this.themeCourant();
        this.boutonTargets.forEach((bouton) => {
            bouton.setAttribute('aria-pressed', sombre ? 'true' : 'false');
            bouton.setAttribute('aria-label', sombre ? 'Activer le thème clair' : 'Activer le thème sombre');
        });
    }
}
