/**
 * Sandbox-Band (KONZEPT-SANDBOX, Vectura-Konfiguration „Sandbox aktiv“) über den gemeinsamen Baustein der Vorlage
 * (ab 4.5.0, DESIGN.md 7.32): ein gelbes Band „SANDBOX – nur Test“ je Seite, auch wenn weitere Plugins es melden.
 * Vectura meldet nur seinen Schalter und den Hilfetext für den Tooltip.
 */
import { registerSandboxBand } from './ld-admin-design/sandbox-band';
import { apiClient } from './ld-admin-design/api';

const HELP_KEY = 'ld-vectura.sandbox.bandHelp';
const HELP_FALLBACK = 'Die Versand-Sandbox ist eingeschaltet (Vectura-Konfiguration „Sandbox aktiv“): Paketscheine des Testversands sind Muster, '
    + 'es gibt keine Verbindung zu Versanddienstleistern.';

// Shopware.Snippet.t ab 6.7; fehlt der Text, bleibt der Schlüssel stehen – dann der feste Text
function helpText() {
    const value = Shopware.Snippet?.t?.(HELP_KEY);

    return value && value !== HELP_KEY ? value : HELP_FALLBACK;
}

registerSandboxBand({
    key: 'vectura',
    isActive: async () => (await apiClient('/_action/ld-vectura').get('/sandbox'))?.data?.active === true,
    help: helpText(),
});
