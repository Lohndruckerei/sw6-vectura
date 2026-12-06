import template from './lv-order-damage-reports.html.twig';
import './lv-order-damage-reports.scss';
import { request, apiErrorMessage, dayLabel, toYmd } from '../lv-order-shipments/shipments';

/** Höchstlänge des Aktenzeichens (Vertrag sendungen.md 7.3). */
export const CARRIER_REFERENCE_MAX = 100;

/**
 * Schadensfälle „Transportschaden“ an der Bestellung (Vertrag sendungen.md 7, Benutzer vec-25-1 a), in der
 * Sendungskarte: Frist „Schaden melden bis“, Link zum Schadensformular des Versanddienstleisters, Datenblock zum
 * Kopieren und „Als gemeldet markieren“ (Datum, Aktenzeichen).
 *
 * Rechte: sehen mit `ld_vectura.viewer` (und `order:read` für die API), melden mit `ld_vectura.editor`
 * (und `order:update`).
 */
export default {
    template,

    inject: ['acl'],

    emits: ['loaded'],

    mixins: [Shopware.Mixin.getByName('lv-design'), Shopware.Mixin.getByName('notification')],

    props: {
        orderId: {
            type: String,
            required: true,
        },

        /** Zähler der Sendungskarte: ändert er sich (Neuladen), lädt auch diese Liste neu. */
        reloadKey: {
            type: Number,
            default: 0,
        },
    },

    data() {
        return {
            reports: [],
            loadError: null,
            expanded: {},
            // „Als gemeldet markieren“
            reportItem: null,
            reportForm: { reportedAt: null, carrierReference: '' },
            reportError: null,
            isReporting: false,
        };
    },

    computed: {
        canRead() {
            return this.acl.can('ld_vectura.viewer') && this.acl.can('order:read');
        },

        canReport() {
            return this.acl.can('ld_vectura.editor') && this.acl.can('order:update');
        },

        locale() {
            return Shopware.Store.get('session').currentLocale ?? 'de-DE';
        },

        referenceTrimmed() {
            return String(this.reportForm.carrierReference ?? '').trim();
        },

        referenceError() {
            if (this.referenceTrimmed.length > CARRIER_REFERENCE_MAX) {
                return { detail: this.$tc('ld-vectura.damage.errorReferenceLength', { max: CARRIER_REFERENCE_MAX }, 0) };
            }

            return null;
        },

        canSubmitReport() {
            return this.referenceTrimmed.length > 0 && !this.referenceError && !this.isReporting;
        },
    },

    watch: {
        orderId: {
            immediate: true,
            handler() {
                this.reports = [];
                this.expanded = {};
                this.load();
            },
        },

        reloadKey() {
            this.load();
        },
    },

    methods: {
        async load() {
            if (!this.canRead || !this.orderId) {
                return;
            }
            const orderId = this.orderId;
            this.loadError = null;
            try {
                const reports = await request('get', `/_action/ld-vectura/order/${orderId}/damage-reports`);
                if (orderId !== this.orderId) {
                    return;
                }
                this.reports = reports ?? [];
                this.$emit('loaded', this.reports);
            } catch (error) {
                if (orderId === this.orderId) {
                    this.reports = [];
                    this.loadError = apiErrorMessage(error, this.$tc.bind(this));
                }
            }
        },

        day(value) {
            return dayLabel(value, this.locale);
        },

        /** Frist als Status (DESIGN 7.2): gemeldet = ok, überschritten = err, sonst warn; ohne Frist kein Status. */
        deadlineStatus(report) {
            const deadline = report.deadline ?? {};
            if (report.reportedAt) {
                return { state: 'ok', label: this.$tc('ld-vectura.damage.statusReported') };
            }
            if (deadline.overdue) {
                return { state: 'err', label: this.$tc('ld-vectura.damage.statusOverdue') };
            }

            return { state: 'warn', label: this.$tc('ld-vectura.damage.statusOpen') };
        },

        deadlineText(report) {
            const deadline = report.deadline ?? {};
            if (!deadline.date) {
                return this.$tc('ld-vectura.damage.deadlineUnknown');
            }
            if (deadline.immediately) {
                return this.$tc('ld-vectura.damage.deadlineImmediately', { date: this.day(deadline.date) }, 0);
            }

            return this.$tc('ld-vectura.damage.deadline', { date: this.day(deadline.date), days: deadline.days }, 0);
        },

        reportedText(report) {
            const parts = [this.$tc('ld-vectura.damage.reportedAt', { date: this.day(report.reportedAt) }, 0)];
            if (report.carrierReference) {
                parts.push(this.$tc('ld-vectura.damage.reference', { reference: report.carrierReference }, 0));
            }
            const name = typeof report.reportedBy?.name === 'string' ? report.reportedBy.name.trim() : '';
            if (name !== '') {
                parts.push(this.$tc('ld-vectura.damage.reportedBy', { name }, 0));
            }

            return parts.join(' · ');
        },

        trackingCodes(report) {
            return report.data?.trackingCodes ?? [];
        },

        toggle(report) {
            this.expanded = { ...this.expanded, [report.id]: !this.expanded[report.id] };
        },

        async copy(report) {
            const text = report.data?.text ?? '';
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    // Rückfall ohne sicheren Kontext (http): verstecktes Textfeld markieren und kopieren
                    const field = document.createElement('textarea');
                    field.value = text;
                    field.setAttribute('readonly', '');
                    field.style.position = 'fixed';
                    field.style.opacity = '0';
                    document.body.appendChild(field);
                    field.select();
                    const ok = document.execCommand('copy');
                    document.body.removeChild(field);
                    if (!ok) {
                        throw new Error('copy failed');
                    }
                }
                this.createNotificationSuccess({ message: this.$tc('ld-vectura.damage.copied') });
            } catch (error) {
                this.expanded = { ...this.expanded, [report.id]: true };
                this.createNotificationWarning({ message: this.$tc('ld-vectura.damage.copyFailed') });
            }
        },

        // ---------- Als gemeldet markieren ----------
        openReport(report) {
            this.reportItem = report;
            this.reportError = null;
            this.reportForm = {
                reportedAt: report.reportedAt ?? toYmd(new Date()),
                carrierReference: report.carrierReference ?? '',
            };
        },

        closeReport() {
            this.reportItem = null;
        },

        async submitReport() {
            if (!this.canSubmitReport) {
                return;
            }
            this.isReporting = true;
            this.reportError = null;
            try {
                const body = { carrierReference: this.referenceTrimmed };
                const reportedAt = toYmd(this.reportForm.reportedAt);
                if (reportedAt) {
                    body.reportedAt = reportedAt;
                }
                const updated = await request('post', `/_action/ld-vectura/damage-report/${this.reportItem.id}/reported`, body);
                this.reports = this.reports.map((report) => (report.id === updated?.id ? updated : report));
                this.reportItem = null;
                this.createNotificationSuccess({ message: this.$tc('ld-vectura.damage.successReported') });
            } catch (error) {
                this.reportError = apiErrorMessage(error, this.$tc.bind(this));
            } finally {
                this.isReporting = false;
            }
        },
    },
};
