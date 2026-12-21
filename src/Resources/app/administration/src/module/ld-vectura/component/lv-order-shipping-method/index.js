import template from './lv-order-shipping-method.html.twig';
import './lv-order-shipping-method.scss';
import { request } from '../lv-order-shipments/shipments';
import {
    isPickup,
    primaryDelivery,
    changeErrorMessage,
    changeWarnings,
} from './shipping-method';

const { Criteria } = Shopware.Data;

/**
 * Knopf „Versandart umstellen“ mit Dialog (Benutzer 06.12.2026): Shopware 6.7 sperrt die Versandart in der
 * Bestellbearbeitung und rechnet die Versandkosten nicht neu. Ablauf: Versandart wählen → Vorschau vorher/nachher →
 * bestätigen → Kern-Endpunkt `POST /api/_action/ld-vectura/order/{orderId}/shipping-method` → Ergebnis mit den
 * echten Beträgen und Warnungen. Danach lädt die Bestellseite eine frische Entwurfsversion.
 *
 * Die Vorschau ist ein Trockenlauf desselben Endpunkts (`dryRun: true`, Vertrag e0e3602): gleiche Antwort, nichts
 * gespeichert, kein Ereignis, keine Mail. Bestätigt wird erst danach mit dem echten Aufruf.
 */
export default {
    template,

    inject: {
        repositoryFactory: 'repositoryFactory',
        acl: 'acl',
        swOrderDetailOnReloadEntityData: {
            from: 'swOrderDetailOnReloadEntityData',
            default: null,
        },
    },

    emits: ['changed'],

    mixins: [Shopware.Mixin.getByName('ldd-design'), Shopware.Mixin.getByName('notification')],

    props: {
        orderId: {
            type: String,
            required: true,
        },
        /** Ohne Bestellseite (Versand-Arbeitsplatz): die Bestellung selbst laden, nicht aus dem Store der Bestellseite. */
        standalone: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    data() {
        return {
            isOpen: false,
            ownOrder: null,
            shippingMethods: [],
            isLoadingMethods: false,
            selectedId: null,
            isSaving: false,
            error: null,
            result: null,
            // Trockenlauf
            preview: null,
            isPreviewing: false,
            previewError: null,
            previewToken: 0,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('ld_vectura.ship') && this.acl.can('order:update');
        },

        orderStore() {
            return Shopware.Store.get('swOrderDetail');
        },

        order() {
            return this.standalone ? this.ownOrder : this.orderStore.order;
        },

        /** Offene Änderungen in Shopwares Bestellbearbeitung: erst speichern oder verwerfen. */
        hasOpenEdits() {
            return !this.standalone && !!this.orderStore.isEditing;
        },

        delivery() {
            return primaryDelivery(this.order);
        },

        disabledReason() {
            if (!this.canEdit) {
                return this.$tc('ld-vectura.shippingMethod.disabledNoPermission');
            }
            if (this.standalone && !this.order) {
                // wird erst beim Öffnen geladen (viele Karten auf einer Seite)
                return null;
            }
            if (!this.order) {
                return this.$tc('ld-vectura.shippingMethod.disabledLoading');
            }
            if (!this.delivery) {
                return this.$tc('ld-vectura.shippingMethod.disabledNoDelivery');
            }
            if (this.hasOpenEdits) {
                return this.$tc('ld-vectura.shippingMethod.disabledOpenEdits');
            }

            return null;
        },

        currentId() {
            return this.delivery?.shippingMethodId ?? null;
        },

        methodOptions() {
            return this.shippingMethods
                .filter((method) => method.active || method.id === this.currentId)
                .map((method) => ({
                    value: method.id,
                    label: method.id === this.currentId
                        ? this.$tc('ld-vectura.shippingMethod.optionCurrent', { name: this.methodName(method.id) }, 0)
                        : this.methodName(method.id),
                }));
        },

        isUnchanged() {
            return !this.selectedId || this.selectedId === this.currentId;
        },

        currencyCode() {
            return this.order?.currency?.isoCode ?? 'EUR';
        },

        taxStatus() {
            return this.order?.price?.taxStatus ?? this.order?.taxStatus ?? 'gross';
        },

        /**
         * Beschriftung der Beträge: `shippingTotal` folgt dem Steuerstatus der Bestellung (B2B: netto),
         * `amountTotal` ist immer der Endbetrag inkl. MwSt. (steuerfrei: ohne MwSt.).
         */
        amountLabels() {
            const shipping = this.taxStatus === 'gross' ? 'gross' : 'net';
            const total = this.taxStatus === 'tax-free' ? 'taxFree' : 'inclTax';

            return {
                shipping: this.$tc(`ld-vectura.shippingMethod.taxStatus.${shipping}`),
                total: this.$tc(`ld-vectura.shippingMethod.taxStatus.${total}`),
            };
        },

        /** Warnungen aus dem Trockenlauf (gleiche Objekte wie beim echten Umstellen). */
        previewWarnings() {
            return this.preview ? changeWarnings(this.preview.warnings, this.$tc.bind(this), true) : [];
        },

        /** Bestätigen erst, wenn der Trockenlauf zur gewählten Versandart fertig und fehlerfrei ist. */
        canConfirm() {
            return !this.isUnchanged && !!this.preview && this.preview.shippingMethodId === this.selectedId
                && !this.isPreviewing && !this.previewError && !this.isSaving;
        },

        resultWarnings() {
            return this.result ? changeWarnings(this.result.warnings, this.$tc.bind(this)) : [];
        },

        previewRows() {
            if (this.preview && !this.isPreviewing) {
                return this.responseRows(this.preview, this.currentId);
            }
            const pending = this.isUnchanged ? '–' : this.$tc('ld-vectura.shippingMethod.textCalculating');

            return this.rows({
                method: this.methodName(this.currentId),
                pickup: isPickup(this.currentId),
                shipping: this.money(this.order?.shippingTotal),
                total: this.money(this.order?.amountTotal),
            }, {
                method: this.isUnchanged ? '–' : this.methodName(this.selectedId),
                pickup: this.isUnchanged ? null : isPickup(this.selectedId),
                shipping: pending,
                total: pending,
            }, true);
        },

        resultRows() {
            return this.result ? this.responseRows(this.result, this.result.previousShippingMethodId) : [];
        },
    },

    watch: {
        selectedId() {
            this.runPreview();
        },
    },

    methods: {
        async loadOwnOrder() {
            const criteria = new Criteria(1, 1);
            criteria.addAssociation('deliveries.shippingMethod');
            criteria.addAssociation('currency');
            try {
                this.ownOrder = await this.repositoryFactory.create('order').get(this.orderId, Shopware.Context.api, criteria);
            } catch (error) {
                this.ownOrder = null;
            }
        },

        methodName(id) {
            if (!id) {
                return '–';
            }
            const method = this.shippingMethods.find((item) => item.id === id);
            const deliveryMethod = this.delivery?.shippingMethod?.id === id ? this.delivery.shippingMethod : null;

            return method?.translated?.name || method?.name
                || deliveryMethod?.translated?.name || deliveryMethod?.name
                || this.$tc('ld-vectura.shippingMethod.unknownMethod');
        },

        money(value) {
            if (value === null || value === undefined || Number.isNaN(Number(value))) {
                return '–';
            }

            return Shopware.Utils.format.currency(Number(value), this.currencyCode);
        },

        pickupLabel(value) {
            if (value === null) {
                return '–';
            }

            return this.$tc(`ld-vectura.shippingMethod.${value ? 'pickupYes' : 'pickupNo'}`);
        },

        rows(before, after, preview) {
            return [
                { key: 'method', before: before.method, after: after.method, changed: before.method !== after.method },
                {
                    key: 'pickup',
                    before: this.pickupLabel(before.pickup),
                    after: this.pickupLabel(after.pickup),
                    changed: after.pickup !== null && before.pickup !== after.pickup,
                },
                { key: 'shipping', before: before.shipping, after: after.shipping, changed: !preview && before.shipping !== after.shipping, muted: preview },
                { key: 'total', before: before.total, after: after.total, changed: !preview && before.total !== after.total, muted: preview },
            ];
        },

        /** Zeilen aus einer Antwort des Endpunkts (Trockenlauf oder echt). */
        responseRows(data, previousShippingMethodId) {
            return this.rows({
                method: this.methodName(previousShippingMethodId),
                pickup: !!data.previousPickup,
                shipping: this.money(data.shippingCosts?.before),
                total: this.money(data.amountTotal?.before),
            }, {
                method: this.methodName(data.shippingMethodId),
                pickup: !!data.pickup,
                shipping: this.money(data.shippingCosts?.after),
                total: this.money(data.amountTotal?.after),
            }, false);
        },

        body(dryRun) {
            return {
                shippingMethodId: this.selectedId,
                orderDeliveryId: this.delivery.id,
                dryRun,
            };
        },

        /**
         * Trockenlauf zur gewählten Versandart. Nur die Antwort des letzten Aufrufs zählt (schnelles Umwählen).
         */
        async runPreview() {
            const token = ++this.previewToken;
            this.preview = null;
            this.previewError = null;
            this.error = null;
            if (this.isUnchanged || !this.delivery) {
                this.isPreviewing = false;

                return;
            }
            this.isPreviewing = true;
            try {
                const data = await request('post', `/_action/ld-vectura/order/${this.orderId}/shipping-method`, this.body(true));
                if (token !== this.previewToken) {
                    return;
                }
                if (data?.dryRun !== true) {
                    // Sicherheitsnetz: Ein Kern ohne Trockenlauf hätte umgestellt – dann Ergebnis zeigen, nicht bestätigen lassen.
                    this.result = { ...data, previousShippingMethodId: this.currentId };
                    await this.reloadOrder();

                    return;
                }
                this.preview = data;
            } catch (error) {
                if (token === this.previewToken) {
                    this.previewError = changeErrorMessage(error, this.$tc.bind(this));
                }
            } finally {
                if (token === this.previewToken) {
                    this.isPreviewing = false;
                }
            }
        },

        async open() {
            if (this.disabledReason) {
                return;
            }
            if (this.standalone) {
                // frisch laden: Versandart kann sich seit dem letzten Öffnen geändert haben
                await this.loadOwnOrder();
                if (this.disabledReason) {
                    return;
                }
            }
            this.isOpen = true;
            this.error = null;
            this.result = null;
            this.preview = null;
            this.previewError = null;
            this.selectedId = null;
            await this.loadMethods();
        },

        close() {
            this.isOpen = false;
            this.previewToken += 1;
        },

        async loadMethods() {
            if (this.shippingMethods.length > 0) {
                return;
            }
            this.isLoadingMethods = true;
            try {
                const criteria = new Criteria(1, 100);
                criteria.addSorting(Criteria.sort('position', 'ASC'));
                criteria.addSorting(Criteria.sort('name', 'ASC'));
                const methods = await this.repositoryFactory.create('shipping_method').search(criteria, Shopware.Context.api);
                this.shippingMethods = [...methods];
            } catch (error) {
                this.error = changeErrorMessage(error, this.$tc.bind(this));
            } finally {
                this.isLoadingMethods = false;
            }
        },

        async submit() {
            if (!this.canConfirm) {
                return;
            }
            const previousShippingMethodId = this.currentId;
            this.isSaving = true;
            this.error = null;
            try {
                const data = await request('post', `/_action/ld-vectura/order/${this.orderId}/shipping-method`, this.body(false));
                this.result = { ...data, previousShippingMethodId };
                this.createNotificationSuccess({
                    message: this.$tc('ld-vectura.shippingMethod.success', { name: this.methodName(data.shippingMethodId) }, 0),
                });
                this.$emit('changed', this.result);
                await this.reloadOrder();
            } catch (error) {
                this.error = changeErrorMessage(error, this.$tc.bind(this));
            } finally {
                this.isSaving = false;
            }
        },

        /**
         * Die Bestellseite arbeitet in einer Entwurfsversion, die jetzt veraltet ist: verwerfen, neue anlegen und die
         * Bestellung neu laden (wie Shopwares „Abbrechen“ in der Bestellbearbeitung). Offene Änderungen gibt es hier
         * nicht, der Knopf ist dann gesperrt.
         */
        async reloadOrder() {
            if (this.standalone) {
                await this.loadOwnOrder();

                return;
            }
            const store = this.orderStore;
            const repository = this.repositoryFactory.create('order');
            const oldContext = store.versionContext;
            store.setLoading(['order', true]);
            try {
                store.versionContext = Shopware.Context.api;
                if (oldContext?.versionId && oldContext.versionId !== Shopware.Context.api.liveVersionId) {
                    await repository.deleteVersion(this.orderId, oldContext.versionId).catch(() => {});
                }
                store.versionContext = await repository.createVersion(this.orderId);
                if (this.swOrderDetailOnReloadEntityData) {
                    await this.swOrderDetailOnReloadEntityData(false);
                }
            } catch (error) {
                this.createNotificationWarning({ message: this.$tc('ld-vectura.shippingMethod.reloadFailed') });
            } finally {
                store.setLoading(['order', false]);
            }
        },
    },
};
