import template from './lv-order-shipping-method.html.twig';
import './lv-order-shipping-method.scss';
import { request } from '../lv-order-shipments/shipments';
import {
    isPickup,
    primaryDelivery,
    changeErrorMessage,
    changeWarnings,
    READY_FIELD,
} from './shipping-method';

const { Criteria } = Shopware.Data;

/**
 * Knopf „Versandart umstellen“ mit Dialog (Benutzer 06.12.2026): Shopware 6.7 sperrt die Versandart in der
 * Bestellbearbeitung und rechnet die Versandkosten nicht neu. Ablauf: Versandart wählen → Vorschau vorher/nachher →
 * bestätigen → Kern-Endpunkt `POST /api/_action/ld-vectura/order/{orderId}/shipping-method` → Ergebnis mit den
 * echten Beträgen und Warnungen. Danach lädt die Bestellseite eine frische Entwurfsversion.
 *
 * Der Endpunkt kennt (noch) keinen Trockenlauf: Die Vorschau zeigt deshalb die bisherigen Beträge und „wird neu
 * berechnet“; die neuen Beträge stehen nach dem Umstellen im Ergebnis.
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

    mixins: [Shopware.Mixin.getByName('lv-design'), Shopware.Mixin.getByName('notification')],

    props: {
        orderId: {
            type: String,
            required: true,
        },

        /** Anzahl nicht stornierter Sendungen (aus der Sendungskarte), für den Hinweis vor dem Umstellen. */
        activeShipments: {
            type: Number,
            default: 0,
        },
    },

    data() {
        return {
            isOpen: false,
            shippingMethods: [],
            isLoadingMethods: false,
            selectedId: null,
            isSaving: false,
            error: null,
            result: null,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('order:update');
        },

        orderStore() {
            return Shopware.Store.get('swOrderDetail');
        },

        order() {
            return this.orderStore.order;
        },

        /** Offene Änderungen in Shopwares Bestellbearbeitung: erst speichern oder verwerfen. */
        hasOpenEdits() {
            return !!this.orderStore.isEditing;
        },

        delivery() {
            return primaryDelivery(this.order);
        },

        disabledReason() {
            if (!this.canEdit) {
                return this.$tc('ld-vectura.shippingMethod.disabledNoPermission');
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

        taxStatusLabel() {
            const status = this.order?.price?.taxStatus ?? this.order?.taxStatus ?? 'gross';

            return this.$tc(`ld-vectura.shippingMethod.taxStatus.${status === 'net' || status === 'tax-free' ? 'net' : 'gross'}`);
        },

        /** Was schon passiert ist und nach dem Umstellen bleibt (Vertrag: gesperrt wird nichts). */
        expectedWarnings() {
            if (this.isUnchanged) {
                return [];
            }
            const warnings = [];
            if (this.activeShipments > 0) {
                warnings.push({ code: 'had_shipments' });
            }
            if (this.order?.customFields?.[READY_FIELD]) {
                warnings.push({ code: 'pickup_ready_sent' });
            }

            return changeWarnings(warnings, this.$tc.bind(this));
        },

        resultWarnings() {
            return this.result ? changeWarnings(this.result.warnings, this.$tc.bind(this)) : [];
        },

        previewRows() {
            const before = {
                method: this.methodName(this.currentId),
                pickup: isPickup(this.currentId),
                shipping: this.money(this.order?.shippingTotal),
                total: this.money(this.order?.amountTotal),
            };
            const recalculated = this.$tc('ld-vectura.shippingMethod.textRecalculated');
            const after = {
                method: this.isUnchanged ? '–' : this.methodName(this.selectedId),
                pickup: this.isUnchanged ? null : isPickup(this.selectedId),
                shipping: this.isUnchanged ? '–' : recalculated,
                total: this.isUnchanged ? '–' : recalculated,
            };

            return this.rows(before, after, true);
        },

        resultRows() {
            if (!this.result) {
                return [];
            }
            const data = this.result;

            return this.rows({
                method: this.methodName(data.previousShippingMethodId),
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
    },

    methods: {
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

        async open() {
            if (this.disabledReason) {
                return;
            }
            this.isOpen = true;
            this.error = null;
            this.result = null;
            this.selectedId = null;
            await this.loadMethods();
        },

        close() {
            this.isOpen = false;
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
            if (this.isUnchanged || this.isSaving) {
                return;
            }
            const previousShippingMethodId = this.currentId;
            this.isSaving = true;
            this.error = null;
            try {
                const data = await request('post', `/_action/ld-vectura/order/${this.orderId}/shipping-method`, {
                    shippingMethodId: this.selectedId,
                    orderDeliveryId: this.delivery.id,
                });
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
