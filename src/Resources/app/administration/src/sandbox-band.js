/**
 * Gelbes Band „SANDBOX – nur Test“ (KONZEPT-SANDBOX, Vectura-Konfiguration „Sandbox aktiv“). Fest oben in der Mitte über
 * jeder Seite der Administration, klickt nicht dazwischen (pointer-events: none). Farben wie die Warn-Tokens des
 * Admin-Designs (--ldd-warn*), hier fest, weil das Band außerhalb der Design-Wurzel liegt.
 */
const BAND_ID = 'lv-sandbox-band';

// Shopware.Snippet.t ab 6.7; fehlt der Text, bleibt der Schlüssel stehen – dann der feste Text
function text(key, fallback) {
    const value = Shopware.Snippet?.t?.(key);

    return value && value !== key ? value : fallback;
}

function showBand(active) {
    const existing = document.getElementById(BAND_ID);
    if (!active) {
        existing?.remove();

        return;
    }
    if (existing) {
        return;
    }
    const band = document.createElement('div');
    band.id = BAND_ID;
    band.setAttribute('role', 'status');
    band.textContent = text('ld-vectura.sandbox.band', 'SANDBOX – nur Test');
    band.title = text('ld-vectura.sandbox.bandHelp', '');
    Object.assign(band.style, {
        position: 'fixed',
        top: '0',
        left: '50%',
        transform: 'translateX(-50%)',
        zIndex: '100000',
        padding: '3px 18px',
        background: '#fbaf18',
        color: '#3d2600',
        border: '1px solid #975a00',
        borderTop: 'none',
        borderRadius: '0 0 6px 6px',
        font: '700 12px/1.4 Inter, -apple-system, sans-serif',
        letterSpacing: '0.06em',
        boxShadow: '0 2px 6px rgba(0, 0, 0, 0.15)',
        pointerEvents: 'none',
    });
    document.body.appendChild(band);
}

let lastCheck = 0;

async function check() {
    try {
        const loginService = Shopware.Service('loginService');
        if (!loginService?.isLoggedIn()) {
            showBand(false);

            return;
        }
        lastCheck = Date.now();
        const { httpClient } = Shopware.Application.getContainer('init');
        const response = await httpClient.get('/_action/ld-vectura/sandbox', {
            headers: { Authorization: `Bearer ${loginService.getToken()}` },
        });
        showBand(response.data?.data?.active === true);
    } catch {
        // ohne Antwort kein Band
    }
}

// Nach dem Start und bei Seitenwechseln prüfen (nach der Anmeldung sofort, sonst höchstens einmal je Minute)
window.addEventListener('hashchange', () => {
    if (lastCheck === 0 || Date.now() - lastCheck > 60000) {
        check();
    }
});
window.setTimeout(check, 1500);
