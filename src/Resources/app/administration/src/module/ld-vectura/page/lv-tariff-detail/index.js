import { FORMAT_SCOPES, formatMoney, tariffState, tierFor } from '../../constants';
import detailPage from '../../detail-page';

/**
 * Kundentarif je Zone × Versandart (KONZEPT 4.1, UMSETZUNG 2.1): Grundpreis, Freibetrag, Format-/Verpackungsstaffel
 * mit Live-Vorschau. Beträge netto in EUR; der Warenkorb rechnet sie serverseitig (VecturaCartProcessor).
 */
export default {
    template: `
<lv-detail-page
    icon="regular-euro"
    :title="pageTitle"
    :status="status"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    :tabs="tabItems"
    :groups="{ tariff: $tc('ld-vectura.areas.tariff.title') }"
    v-model:active="activeTab"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span v-if="entity.zone">{{ entity.zone.name }}</span>
        <span v-if="entity.shippingMethod">{{ entity.shippingMethod.translated?.name || entity.shippingMethod.name }}</span>
        <span>{{ $tc('ld-vectura.tariff.labelBasePrice') }}: {{ money(entity.basePrice) }}</span>
    </template>
    <template #header-chips>
        <lv-chip color="c1" icon="regular-euro" :label="money(entity.basePrice)" />
        <lv-chip v-if="entity.freeFrom" color="c3" icon="regular-star" :label="$tc('ld-vectura.tariff.chipFreeFrom', { amount: money(entity.freeFrom) }, 0)" />
    </template>
    <template #header-stats>
        <span class="lv-header__stat"><b>{{ money(entity.basePrice) }}</b>{{ $tc('ld-vectura.tariff.labelBasePrice') }}</span>
        <span class="lv-header__stat"><b>{{ tiers.length }}</b>{{ $tc('ld-vectura.tariff.tabs.tiers') }}</span>
        <span class="lv-header__stat"><b>{{ entity.freeFrom ? money(entity.freeFrom) : '–' }}</b>{{ $tc('ld-vectura.tariff.labelFreeFrom') }}</span>
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <lv-info-card name="tariff-detail" :title="$tc('ld-vectura.tariff.info.title')">
                {{ $tc('ld-vectura.tariff.info.detail') }}
            </lv-info-card>

            <mt-card position-identifier="lv-tariff-detail-base" :title="$tc('ld-vectura.general.cardBase')">
                <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
                    <mt-text-field
                        v-model="entity.name"
                        name="name"
                        :label="$tc('ld-vectura.tariff.labelName')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderName')"
                        :help-text="$tc('ld-vectura.tariff.helpName')"
                        :error="entityNameError"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <sw-entity-single-select
                        v-model:value="entity.zoneId"
                        entity="ld_vectura_zone"
                        label-property="name"
                        :label="$tc('ld-vectura.tariff.labelZone')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderZone')"
                        :help-text="$tc('ld-vectura.tariff.helpZone')"
                        :error="zoneError"
                        :disabled="!canEdit || undefined"
                        required
                        @update:value="onZoneChange"
                    />
                    <sw-entity-single-select
                        v-model:value="entity.shippingMethodId"
                        entity="shipping_method"
                        label-property="translated.name"
                        :label="$tc('ld-vectura.tariff.labelShippingMethod')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderShippingMethod')"
                        :help-text="$tc('ld-vectura.tariff.helpShippingMethod')"
                        :error="methodError"
                        :disabled="!canEdit || undefined"
                        required
                        @update:value="onMethodChange"
                    />
                </sw-container>
                <mt-switch
                    v-model="entity.active"
                    name="active"
                    bordered
                    :label="$tc('ld-vectura.tariff.labelActive')"
                    :help-text="$tc('ld-vectura.tariff.helpActive')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>

            <mt-card position-identifier="lv-tariff-detail-price" :title="$tc('ld-vectura.tariff.cardPrice')">
                <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                    <mt-number-field
                        v-model="entity.basePrice"
                        name="basePrice"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelBasePrice')"
                        :help-text="$tc('ld-vectura.tariff.helpBasePrice')"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <mt-number-field
                        v-model="entity.freeFrom"
                        name="freeFrom"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelFreeFrom')"
                        :help-text="$tc('ld-vectura.tariff.helpFreeFrom')"
                        :hint="$tc('ld-vectura.tariff.hintFreeFrom')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.perAdditionalSource"
                        name="perAdditionalSource"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelPerAdditionalSource')"
                        :help-text="$tc('ld-vectura.tariff.helpPerAdditionalSource')"
                        :hint="$tc('ld-vectura.tariff.hintLater')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-select
                        v-model="entity.formatScope"
                        name="formatScope"
                        :options="scopeOptions"
                        :label="$tc('ld-vectura.tariff.labelFormatScope')"
                        :help-text="$tc('ld-vectura.tariff.helpFormatScope')"
                        :disabled="!canEdit || undefined"
                    />
                </sw-container>
                <mt-textarea
                    v-model="entity.notes"
                    name="notes"
                    :label="$tc('ld-vectura.general.labelNotes')"
                    :help-text="$tc('ld-vectura.tariff.helpNotes')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>
        </template>

        <template v-else-if="active === 'tiers'">
            <lv-info-card name="tariff-tiers" :title="$tc('ld-vectura.tariff.tiers.infoTitle')">
                {{ $tc('ld-vectura.tariff.tiers.infoText') }}
            </lv-info-card>

            <mt-card position-identifier="lv-tariff-detail-preview" :title="$tc('ld-vectura.tariff.preview.title')">
                <sw-container columns="minmax(200px, 260px) 1fr" gap="0 30px" align="center">
                    <mt-number-field
                        v-model="previewMm"
                        name="previewMm"
                        number-type="int"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.preview.label')"
                        :help-text="$tc('ld-vectura.tariff.preview.help')"
                    />
                    <p class="lv-tariff-preview" aria-live="polite">{{ previewText }}</p>
                </sw-container>
            </mt-card>

            <mt-card position-identifier="lv-tariff-detail-tiers" :title="$tc('ld-vectura.tariff.tiers.title')">
                <sw-empty-state
                    v-if="!tiers.length"
                    :title="$tc('ld-vectura.tariff.tiers.emptyTitle')"
                    :subline="$tc('ld-vectura.tariff.tiers.emptyText')"
                    icon="regular-crop"
                    :absolute="false"
                >
                    <template #actions>
                        <mt-button variant="primary" :disabled="!canEdit || undefined" @click="addTier">
                            {{ $tc('ld-vectura.tariff.tiers.add') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <template v-else>
                    <table class="lv-transit lv-tiers">
                        <thead>
                            <tr>
                                <th class="is--number">{{ $tc('ld-vectura.tariff.tiers.columnFrom') }}</th>
                                <th class="is--number">{{ $tc('ld-vectura.tariff.tiers.columnPrice') }}</th>
                                <th>{{ $tc('ld-vectura.tariff.tiers.columnLabel') }}</th>
                                <th>{{ $tc('ld-vectura.tariff.tiers.columnRange') }}</th>
                                <th class="is--action"><span class="lv-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(tier, index) in tiers" :key="tier.id" :class="{ 'is--hit': previewTier && previewTier.id === tier.id }">
                                <td class="is--number">
                                    <mt-number-field
                                        v-model="tier.fromMm"
                                        number-type="int"
                                        :min="0"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnFrom')"
                                        :error="tierErrors[tier.id]"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td class="is--number">
                                    <mt-number-field
                                        v-model="tier.price"
                                        number-type="float"
                                        :digits="2"
                                        :min="0"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnPrice')"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td>
                                    <mt-text-field
                                        v-model="tier.label"
                                        :placeholder="$tc('ld-vectura.tariff.tiers.placeholderLabel')"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnLabel')"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td class="lv-muted">{{ rangeText(index) }}</td>
                                <td class="is--action">
                                    <button
                                        v-if="canEdit"
                                        v-tooltip="$tc('ld-vectura.tariff.tiers.remove')"
                                        type="button"
                                        class="lv-transit__clear"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.remove')"
                                        @click="removeTier(tier)"
                                    >
                                        <mt-icon name="regular-trash" size="14px" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="lv-tiers__actions">
                        <mt-button variant="secondary" size="small" :disabled="!canEdit || undefined" @click="addTier">
                            <mt-icon name="regular-plus-circle" size="14px" />
                            {{ $tc('ld-vectura.tariff.tiers.add') }}
                        </mt-button>
                    </div>
                </template>
            </mt-card>
        </template>
    </template>
</lv-detail-page>`,

    mixins: [detailPage({
        entity: 'ld_vectura_tariff',
        idProp: 'tariffId',
        indexRoute: 'ld.vectura.tariff',
        detailRoute: 'ld.vectura.tariffDetail',
        headline: 'ld-vectura.tariff.newTitle',
        associations: ['zone', 'shippingMethod', 'formatTiers'],
        defaults: { active: true, basePrice: 0, perAdditionalSource: 0, freeFrom: null, formatScope: 'order' },
        tabs: ['base', 'tiers'],
        duplicateMessage: 'ld-vectura.tariff.errorDuplicate',
    })],

    props: {
        tariffId: { type: String, required: false, default: null },
    },

    data() {
        return { previewMm: 1250, zoneError: null, methodError: null, tierErrors: {}, pickedZone: null, pickedMethod: null };
    },

    computed: {
        status() {
            if (!this.entity) {
                return null;
            }
            const { state, key } = tariffState(this.entity);
            return { state, label: this.$tc(key) };
        },

        tierRepository() {
            return this.repositoryFactory.create('ld_vectura_format_tier');
        },

        tiers() {
            return [...(this.entity?.formatTiers ?? [])].sort((a, b) => (a.fromMm ?? 0) - (b.fromMm ?? 0));
        },

        scopeOptions() {
            return FORMAT_SCOPES.map((scope) => ({
                value: scope,
                label: this.$tc(`ld-vectura.tariff.scopes.${scope}`),
                disabled: scope === 'shipment',
            }));
        },

        previewTier() {
            return tierFor(this.tiers, Number(this.previewMm) || 0);
        },

        previewText() {
            const length = new Intl.NumberFormat('de-DE').format(Number(this.previewMm) || 0);
            const surcharge = this.previewTier?.price ?? 0;
            const base = Number(this.entity?.basePrice) || 0;

            if (!this.previewTier || surcharge <= 0) {
                return this.$tc('ld-vectura.tariff.preview.none', { length, base: this.money(base) }, 0);
            }

            return this.$tc('ld-vectura.tariff.preview.result', {
                length,
                from: new Intl.NumberFormat('de-DE').format(this.previewTier.fromMm),
                base: this.money(base),
                surcharge: this.money(surcharge),
                total: this.money(base + surcharge),
            }, 0);
        },

        tabItems() {
            return [
                { name: 'base', label: this.$tc('ld-vectura.tariff.tabs.base'), icon: 'regular-euro', group: 'tariff' },
                { name: 'tiers', label: this.$tc('ld-vectura.tariff.tabs.tiers'), icon: 'regular-crop', group: 'tariff', count: this.tiers.length },
            ];
        },
    },

    methods: {
        money(value) {
            return formatMoney(value);
        },

        afterLoad() {
            this.zoneError = null;
            this.methodError = null;
            this.tierErrors = {};
        },

        onZoneChange(id, item) {
            this.zoneError = null;
            this.pickedZone = item?.name ?? null;
            this.suggestName(this.pickedZone ?? this.entity.zone?.name, this.pickedMethod ?? this.entity.shippingMethod?.translated?.name);
        },

        onMethodChange(id, item) {
            this.methodError = null;
            this.pickedMethod = item?.translated?.name ?? item?.name ?? null;
            this.suggestName(this.pickedZone ?? this.entity.zone?.name, this.pickedMethod);
        },

        suggestName(zone, method) {
            if (!this.entity.name && zone && method) {
                this.entity.name = `${zone} · ${method}`;
            }
        },

        addTier() {
            const tier = this.tierRepository.create(Shopware.Context.api);
            const last = this.tiers[this.tiers.length - 1];
            tier.tariffId = this.entity.id;
            tier.fromMm = last ? last.fromMm + 100 : 500;
            tier.price = last ? last.price : 0;
            tier.label = null;
            this.entity.formatTiers.add(tier);
        },

        removeTier(tier) {
            this.entity.formatTiers.remove(tier.id);
        },

        rangeText(index) {
            const tier = this.tiers[index];
            const next = this.tiers[index + 1];
            const fmt = (value) => new Intl.NumberFormat('de-DE').format(value);

            return next
                ? this.$tc('ld-vectura.tariff.tiers.range', { from: fmt(tier.fromMm), to: fmt(next.fromMm - 1) }, 0)
                : this.$tc('ld-vectura.tariff.tiers.rangeOpen', { from: fmt(tier.fromMm) }, 0);
        },

        beforeSave() {
            this.zoneError = this.entity.zoneId ? null : { detail: this.$tc('ld-vectura.tariff.errorZone') };
            this.methodError = this.entity.shippingMethodId ? null : { detail: this.$tc('ld-vectura.tariff.errorShippingMethod') };

            const seen = {};
            const errors = {};
            this.tiers.forEach((tier) => {
                if (!Number.isInteger(tier.fromMm) || tier.fromMm < 0) {
                    errors[tier.id] = { detail: this.$tc('ld-vectura.tariff.tiers.errorFrom') };
                } else if (seen[tier.fromMm]) {
                    errors[tier.id] = { detail: this.$tc('ld-vectura.tariff.tiers.errorDuplicate') };
                }
                seen[tier.fromMm] = true;
                tier.price = Math.max(0, Number(tier.price) || 0);
                tier.label = (tier.label ?? '').trim() || null;
            });
            this.tierErrors = errors;
            this.entity.basePrice = Math.max(0, Number(this.entity.basePrice) || 0);
            this.entity.freeFrom = Number(this.entity.freeFrom) > 0 ? Number(this.entity.freeFrom) : null;
            this.entity.formatScope = 'order';

            if (Object.keys(errors).length) {
                this.activeTab = 'tiers';
            } else if (this.zoneError || this.methodError) {
                this.activeTab = 'base';
            }

            return !this.zoneError && !this.methodError && !Object.keys(errors).length;
        },
    },
};
