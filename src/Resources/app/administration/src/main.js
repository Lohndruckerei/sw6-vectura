// Vectura – Administration. Gemeinsames Lohndruckerei-Admin-Design (generiert, Präfix lv-).
import './ld-admin-design';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import './module/ld-vectura';
import './rule';
import './extension/sw-order-detail-general';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);
