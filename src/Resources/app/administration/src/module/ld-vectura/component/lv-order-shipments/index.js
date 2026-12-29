import template from './lv-order-shipments.html.twig';
import './lv-order-shipments.scss';
import { request, withTimeoutRetry, apiErrorMessage, labelPdfUrl, warningMessages, splitTrackingCodes, openQuantities, positionNumber } from './shipments';
import { formatDate, formatDateTime } from '../../../../ld-admin-design/format';
import { pickupNote } from '../lv-order-shipping-method/shipping-method';

const { Criteria } = Shopware.Data;

/** Herkunft (`origin`) → Chip (DESIGN 7.3): Farbe und Icon fest, Text aus Snippet. */
const ORIGINS = {
    supplier_message: { color: 'c1', icon: 'regular-cloud-download' },
    manual: { color: 'c3', icon: 'regular-user' },
    internal: { color: 'c2', icon: 'regular-printer' },
    label: { color: 'c4', icon: 'regular-file-text' },
};

/** Carrier-Farben laut DESIGN.md 3 (in allen Plugins gleich). */
const CARRIER_COLORS = { gls: 'c1', dpd: 'c2', dhl: 'c3', post: 'c3', ups: 'c4' };

/** Gründe für ein Storno von Hand (`reasonCode`, Vertrag Sendungen Abschnitt 3). */
export const CANCEL_REASONS = ['manual', 'wrong_address', 'duplicate'];

/**
 * Sendungen an der Bestellung (Runde 18-2): Liste, Sendung von Hand anlegen, Storno.
 * Lesen mit `order:read`, Anlegen und Storno nur mit `ld_vectura.ship` (ohne `order:update`, Freigabe Benutzer 20.12.2026).
 */
export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('notification')],

    props: {
        orderId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            shipments: [],
            lineItems: [],
            lineItemsOrderId: null,
            loadCount: 0,
            isLoading: false,
            loadError: null,
            // Anlegen
            createForm: null,
            createErrors: [],
            isSaving: false,
            result: null,
            carriers: [],
            // Storno
            cancelItem: null,
            cancelForm: { reasonCode: 'manual', reason: '', customerActionRequired: false },
            cancelError: null,
            isCancelling: false,
            // Paketschein und Versand-Sandbox (sendungen.md 11)
            labelCarriers: [],
            sandboxActive: false,
            labelForm: null,
            labelErrors: [],
            isLabeling: false,
            simulating: null,
        };
    },

    computed: {
        canRead() {
            return this.acl.can('order:read');
        },

        canEdit() {
            return this.acl.can('ld_vectura.ship');
        },

        /** Paketschein und Sandbox-Knöpfe: nur das Recht „Sendungen melden“ (sendungen.md 8.2, ohne order:update) */
        canShip() {
            return this.acl.can('ld_vectura.ship');
        },

        availableLabelCarriers() {
            return this.labelCarriers.filter((carrier) => carrier.available);
        },

        canCreateLabel() {
            return this.canShip && this.availableLabelCarriers.length > 0 && this.shippableItems.length > 0;
        },

        lineItemRepository() {
            return this.repositoryFactory.create('order_line_item');
        },

        lineItemMap() {
            return Object.fromEntries(this.lineItems.map((item) => [item.id, item]));
        },

        /**
         * Versendbare Positionen: nur Ware (`good === true`), gleiche Regel wie die Positionszähler in Vectura und
         * Pecunia. Zuschläge (z. B. lv-surcharge „Verpackung mit Kantenschutz“), Rabatte und Gutschriften nie.
         */
        shippableItems() {
            return this.lineItems.filter((item) => item.good);
        },

        open() {
            return openQuantities(this.shippableItems, this.shipments);
        },

        activeCount() {
            return this.shipments.filter((shipment) => shipment.status !== 'cancelled').length;
        },

        /** Gruppen nur nennen, wenn es mehr als eine gibt oder eine andere als `default`. */
        showGroups() {
            const keys = new Set(this.shipments.map((shipment) => shipment.groupKey ?? 'default'));

            return keys.size > 1 || !keys.has('default');
        },

        resultMessages() {
            return this.result ? warningMessages(this.result.warnings ?? [], this.lineItemMap, this.$tc.bind(this)) : [];
        },

        cancelReasonOptions() {
            return CANCEL_REASONS.map((value) => ({
                value,
                label: this.$tc(`ld-vectura.shipments.cancelReasons.${value}`),
            }));
        },

        /**
         * Bestellnummer für die Positionsnummer im Dialog (aus Shopwares Bestellseite; nur wenn der Store schon diese
         * Bestellung hält, nach einem Wechsel ohne Neuladen sonst die vorige).
         */
        orderNumber() {
            const order = Shopware.Store.get('swOrderDetail').order;

            return order?.id === this.orderId ? order.orderNumber ?? null : null;
        },

        /** Vermerk `ld_vectura_pickup_changed` der Bestellung (aus Shopwares Bestellseite, lädt nach dem Umstellen neu). */
        pickupNote() {
            return pickupNote(Shopware.Store.get('swOrderDetail').order?.customFields);
        },

        selectedCount() {
            return this.createForm?.rows.filter((row) => row.selected && (this.createForm.quantityUnknown || row.quantity > 0)).length ?? 0;
        },
    },

    watch: {
        orderId: {
            immediate: true,
            handler() {
                // Beim Wechsel zu einer anderen Bestellung (ohne Neuladen) gehören die Positionen der vorigen nicht dazu.
                this.lineItems = [];
                this.lineItemsOrderId = null;
                this.shipments = [];
                this.result = null;
                this.load();
            },
        },
    },

    methods: {
        async load() {
            if (!this.canRead || !this.orderId) {
                return;
            }

            const orderId = this.orderId;
            this.loadCount += 1;
            this.isLoading = true;
            this.loadError = null;
            try {
                const [shipments] = await Promise.all([
                    request('get', `/_action/ld-vectura/order/${orderId}/shipments`),
                    this.lineItemsOrderId === orderId ? Promise.resolve() : this.loadLineItems(orderId),
                    this.loadLabelCarriers(),
                ]);
                if (orderId !== this.orderId) {
                    return;
                }
                this.shipments = [...(shipments ?? [])].reverse();
            } catch (error) {
                if (orderId !== this.orderId) {
                    return;
                }
                this.shipments = [];
                this.loadError = apiErrorMessage(error, this.$tc.bind(this));
            } finally {
                if (orderId === this.orderId) {
                    this.isLoading = false;
                }
            }
        },

        /** Versanddienstleister mit Anbindung und Schalter der Sandbox; Fehler (z. B. fehlendes Recht) still. */
        async loadLabelCarriers() {
            try {
                const [carriers, sandbox] = await Promise.all([
                    request('get', '/_action/ld-vectura/label/carriers'),
                    request('get', '/_action/ld-vectura/sandbox'),
                ]);
                this.labelCarriers = carriers ?? [];
                this.sandboxActive = sandbox?.active === true;
            } catch {
                this.labelCarriers = [];
            }
        },

        async loadLineItems(orderId = this.orderId) {
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.equals('orderId', orderId));
            criteria.addSorting(Criteria.sort('position', 'ASC'));
            const items = await this.lineItemRepository.search(criteria, Shopware.Context.api);
            if (orderId !== this.orderId) {
                return;
            }
            this.lineItemsOrderId = orderId;
            this.lineItems = [...items]
                .filter((item) => !item.parentId)
                .map((item) => ({
                    id: item.id,
                    good: item.good === true,
                    position: item.position,
                    label: item.label,
                    productNumber: item.payload?.productNumber ?? null,
                    quantity: item.quantity,
                }));
        },

        // ---------- Anzeige ----------
        statusState(shipment) {
            return shipment.status === 'cancelled' ? 'off' : 'ok';
        },

        statusLabel(shipment) {
            return this.$tc(`ld-vectura.shipments.status.${shipment.status === 'cancelled' ? 'cancelled' : 'shipped'}`);
        },

        originChip(shipment) {
            const origin = ORIGINS[shipment.origin] ? shipment.origin : 'manual';

            return { ...ORIGINS[origin], label: this.$tc(`ld-vectura.shipments.origins.${origin}`) };
        },

        // Schlüssel aus den Stammdaten, sonst der freie Name aus der Meldung (sendungen.md 1.1)
        carrierLabel(shipment) {
            return shipment.carrierKey ? String(shipment.carrierKey).toUpperCase() : (shipment.carrierName ?? '');
        },

        carrierColor(carrierKey) {
            return CARRIER_COLORS[String(carrierKey ?? '').toLowerCase()] ?? 'neutral';
        },

        groupLabel(shipment) {
            const key = shipment.groupKey ?? 'default';

            return key === 'default' ? this.$tc('ld-vectura.shipments.groupDefault') : key;
        },

        /** Ersatzsendung zu einer Reklamation (sendungen.md 7.5): „Ersatz · REKLA_270001 - 1“. */
        replacementLabel(shipment) {
            return shipment.complaintNumber
                ? this.$tc('ld-vectura.shipments.chipReplacementNumber', { number: shipment.complaintNumber }, 0)
                : this.$tc('ld-vectura.shipments.chipReplacement');
        },

        damageCount(shipment) {
            return (shipment.damageReports ?? []).length;
        },

        lineItemLabel(orderLineItemId) {
            return this.lineItemMap[orderLineItemId]?.label ?? this.$tc('ld-vectura.shipments.unknownLineItem');
        },

        /**
         * Wer gemeldet bzw. storniert hat (`actor` / `cancelActor` aus forOrder, Vertrag sendungen.md §2):
         * Name, sonst null – dann zeigt die Karte nur die Herkunft.
         */
        actorLabel(actor) {
            const name = typeof actor?.name === 'string' ? actor.name.trim() : '';

            return name !== '' ? name : null;
        },

        /** Bekannte Gründe als Text, sonst der Schlüssel selbst (z. B. von anderen Plugins). */
        cancelReasonLabel(reasonCode) {
            const key = `ld-vectura.shipments.cancelReasons.${reasonCode}`;

            if (this.$te(key)) {
                return this.$tc(key);
            }

            // Gründe anderer Plugins (Vertrag Sendungen 5: freier Schlüssel) ohne eigenen Text: lesbar mit Schlüssel.
            return this.$tc('ld-vectura.shipments.cancelReasonOther', { code: reasonCode }, 0);
        },

        dateLabel(value) {
            return formatDate(value);
        },

        /** „Weiteres Paket ohne Stückzahl“ (Vertrag Sendungen 5.2): `quantity: null`, `quantityUnknown: true`. */
        isQuantityUnknown(item) {
            return item.quantityUnknown === true || item.quantity === null || item.quantity === undefined;
        },

        dateTimeLabel(value) {
            return formatDateTime(value);
        },

        trackingUrl(shipment, index) {
            return shipment.trackingUrls?.[index] ?? null;
        },

        // ---------- Anlegen ----------
        openCreate() {
            this.result = null;
            this.loadCarriers();
            this.createErrors = [];
            this.createForm = {
                // Ein Schlüssel je Formular: Doppelklick liefert dieselbe Sendung (Vertrag 1, externalId).
                externalId: `manual:${Shopware.Utils.createId()}`,
                trackingText: '',
                carrierKey: null,
                quantityUnknown: false,
                notifyCustomer: true,
                rows: this.shippableItems.map((item) => {
                    const open = this.open[item.id] ?? item.quantity;

                    return {
                        id: item.id,
                        positionNumber: positionNumber(this.orderNumber, item.position),
                        label: item.label,
                        productNumber: item.productNumber,
                        ordered: item.quantity,
                        open,
                        selected: open > 0,
                        quantity: open > 0 ? open : item.quantity,
                    };
                }),
            };
        },

        async loadCarriers() {
            if (this.carriers.length > 0) {
                return;
            }
            try {
                const criteria = new Shopware.Data.Criteria(1, 50);
                criteria.addFilter(Shopware.Data.Criteria.equals('active', true));
                criteria.addSorting(Shopware.Data.Criteria.sort('name', 'ASC'));
                const result = await this.repositoryFactory.create('ld_vectura_carrier').search(criteria);
                this.carriers = result.map((carrier) => ({ value: carrier.code, label: carrier.name }));
            } catch {
                this.carriers = [];
            }
        },

        closeCreate() {
            this.createForm = null;
        },

        async submitCreate() {
            const form = this.createForm;
            // „Menge unbekannt“ = weiteres Paket ohne Stückzahl (Vertrag sendungen.md 5.2): `quantity: null`
            const lineItems = form.rows
                .filter((row) => row.selected && (form.quantityUnknown || row.quantity > 0))
                .map((row) => ({ orderLineItemId: row.id, quantity: form.quantityUnknown ? null : Math.round(row.quantity) }));

            this.createErrors = [];
            if (lineItems.length === 0) {
                this.createErrors = [this.$tc('ld-vectura.shipments.errorNoLineItems')];

                return;
            }

            this.isSaving = true;
            try {
                this.result = (await withTimeoutRetry(() => request('post', `/_action/ld-vectura/order/${this.orderId}/shipments`, {
                    lineItems,
                    trackingCodes: splitTrackingCodes(form.trackingText),
                    ...(form.carrierKey ? { carrierKey: form.carrierKey } : {}),
                    notifyCustomer: !!form.notifyCustomer,
                    externalId: form.externalId,
                }))).data;
                this.createForm = null;
                this.createNotificationSuccess({
                    message: this.$tc(this.result.created
                        ? 'ld-vectura.shipments.successCreated'
                        : 'ld-vectura.shipments.successExisting'),
                });
                await this.load();
            } catch (error) {
                this.createErrors = [apiErrorMessage(error, this.$tc.bind(this))];
            } finally {
                this.isSaving = false;
            }
        },

        // ---------- Sendungsverfolgung (sendungen.md 11.3) ----------
        trackingState(status) {
            return {
                label_created: 'off',
                handed_over: 'ok',
                in_transit: 'ok',
                delivered: 'ok',
                delivery_failed: 'warn',
                returned: 'err',
            }[status] ?? 'off';
        },

        trackingLabel(status) {
            return this.$tc(`ld-vectura.shipments.tracking.status.${status}`);
        },

        isSandboxShipment(shipment) {
            return this.labelCarriers.some((carrier) => carrier.code === shipment.carrierKey && carrier.adapter === 'sandbox');
        },

        canSimulate(shipment) {
            return this.canShip && this.sandboxActive && shipment.status !== 'cancelled'
                && this.isSandboxShipment(shipment) && !['delivered', 'returned'].includes(shipment.trackingStatus);
        },

        canCancelLabel(shipment) {
            return this.canShip && shipment.status !== 'cancelled' && !!shipment.labelReference
                && (shipment.trackingStatus ?? 'label_created') === 'label_created';
        },

        lastTrackingEvents(shipment) {
            return [...(shipment.trackingEvents ?? [])].reverse().slice(0, 6);
        },

        async simulate(shipment, action) {
            this.simulating = `${shipment.shipmentId}:${action}`;
            try {
                await request('post', `/_action/ld-vectura/shipment/${shipment.shipmentId}/sandbox/${action}`);
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorMessage(error, this.$tc.bind(this)) });
            } finally {
                this.simulating = null;
            }
        },

        /** PDF über die Admin-API holen (privater Medienordner) und in einem neuen Fenster zeigen. */
        async openLabel(mediaId) {
            const win = window.open('', '_blank');
            try {
                const url = await labelPdfUrl(mediaId);
                if (win) {
                    win.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
            } catch (error) {
                win?.close();
                this.createNotificationError({ message: this.$tc('ld-vectura.shipments.label.errorPdf') });
            }
        },

        // ---------- Paketschein (sendungen.md 11.2) ----------
        openLabelForm() {
            this.result = null;
            this.labelErrors = [];
            this.labelForm = {
                // Ein Schlüssel je Dialog: ein Doppelklick liefert denselben Schein
                reference: `vectura:${Shopware.Utils.createId()}`,
                carrierKey: this.availableLabelCarriers[0]?.code ?? null,
                weightKg: null,
                notifyCustomer: true,
                // Mengenwahl je Position (B16): vorbelegt mit der offenen Menge, Teilmenge möglich
                rows: this.shippableItems
                    .filter((item) => (this.open[item.id] ?? item.quantity) > 0)
                    .map((item) => {
                        const open = this.open[item.id] ?? item.quantity;

                        return {
                            id: item.id,
                            title: [positionNumber(this.orderNumber, item.position), item.label].filter(Boolean).join(' · '),
                            open,
                            selected: true,
                            quantity: open,
                        };
                    }),
            };
        },

        /** Gewählte Positionen mit gültiger Menge (1 bis offen) */
        labelRowsValid() {
            const rows = (this.labelForm?.rows ?? []).filter((row) => row.selected);

            return rows.length > 0 && rows.every((row) => Number.isInteger(Number(row.quantity)) && Number(row.quantity) >= 1 && Number(row.quantity) <= row.open);
        },

        closeLabelForm() {
            this.labelForm = null;
        },

        async submitLabel() {
            const form = this.labelForm;
            this.isLabeling = true;
            this.labelErrors = [];
            try {
                const weight = Number(form.weightKg);
                // Zeitüberschreitung: mit derselben Referenz nachfragen (der Server sperrt je Referenz, es gibt nie einen zweiten Schein)
                const { data } = await withTimeoutRetry(() => request('post', `/_action/ld-vectura/order/${this.orderId}/label`, {
                    reference: form.reference,
                    carrierKey: form.carrierKey,
                    notifyCustomer: !!form.notifyCustomer,
                    lineItems: form.rows.filter((row) => row.selected).map((row) => ({ orderLineItemId: row.id, quantity: Number(row.quantity) })),
                    packages: [{ weightKg: weight > 0 ? weight : null }],
                }));
                this.labelForm = null;
                this.createNotificationSuccess({
                    message: this.$tc('ld-vectura.shipments.label.success', { code: (data?.trackingCodes ?? []).join(', ') }, 0),
                });
                await this.load();
                if (data?.labelMediaId) {
                    this.openLabel(data.labelMediaId);
                }
            } catch (error) {
                this.labelErrors = [apiErrorMessage(error, this.$tc.bind(this))];
            } finally {
                this.isLabeling = false;
            }
        },

        async cancelLabel(shipment) {
            try {
                const { data, retried } = await withTimeoutRetry(() => request('post', '/_action/ld-vectura/label/cancel', { reference: shipment.labelReference }));
                if (data?.success === false && !(retried && data.errors?.[0]?.code === 'already_cancelled')) {
                    throw new Error(data.errors?.[0]?.detail ?? 'cancel failed');
                }
                this.createNotificationSuccess({ message: this.$tc('ld-vectura.shipments.label.successCancelled') });
                await this.load();
            } catch (error) {
                this.createNotificationError({
                    message: apiErrorMessage(error, this.$tc.bind(this)),
                });
            }
        },

        // ---------- Storno ----------
        openCancel(shipment) {
            this.cancelItem = shipment;
            this.cancelError = null;
            this.cancelForm = { reasonCode: 'manual', reason: '', customerActionRequired: false };
        },

        closeCancel() {
            this.cancelItem = null;
        },

        async submitCancel() {
            this.isCancelling = true;
            this.cancelError = null;
            try {
                const data = await request('post', `/_action/ld-vectura/shipment/${this.cancelItem.shipmentId}/cancel`, {
                    reasonCode: this.cancelForm.reasonCode,
                    reason: this.cancelForm.reason.trim() || null,
                    customerActionRequired: !!this.cancelForm.customerActionRequired,
                });
                this.cancelItem = null;
                this.result = null;
                this.createNotificationSuccess({
                    message: this.$tc(data?.cancelled
                        ? 'ld-vectura.shipments.successCancelled'
                        : 'ld-vectura.shipments.successAlreadyCancelled'),
                });
                await this.load();
            } catch (error) {
                this.cancelError = apiErrorMessage(error, this.$tc.bind(this));
            } finally {
                this.isCancelling = false;
            }
        },
    },
};
