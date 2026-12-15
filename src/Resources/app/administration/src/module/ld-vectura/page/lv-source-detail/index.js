import { SOURCE_TYPES, isValidCutoff, sourceState } from '../../constants';
import detailPage from '../../detail-page';

const { Criteria } = Shopware.Data;

/**
 * Versandquelle: intern oder Lieferant (LieferLotse, ohne Fremdschlüssel), Carrier, Annahmeschluss, Laufzeit je Zone
 * (KONZEPT 4.1, UMSETZUNG 2.1), Kalender und Produktionszeiten (Reiter „Termine“, Vertrag termine.md 3).
 */
export default {
    template: `
<ldd-detail-page
    :language-switch="false"
    icon="regular-warehouse"
    :title="pageTitle"
    :status="status"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    :tabs="tabItems"
    v-model:active="activeTab"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span>{{ $tc('ld-vectura.source.types.' + entity.type) }}</span>
        <span v-if="entity.calendar">{{ $tc('ld-vectura.source.schedule.labelCalendar') }}: {{ entity.calendar.name }}</span>
        <span v-if="entity.cutoff">{{ $tc('ld-vectura.source.labelCutoff') }}: {{ entity.cutoff }}</span>
        <span v-if="entity.isDefault">{{ $tc('ld-vectura.source.labelIsDefault') }}</span>
    </template>
    <template #header-chips>
        <ldd-chip v-for="carrier in carriers" :key="carrier.id" :color="carrier.color" icon="regular-truck" :label="carrier.name" />
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <ldd-info-card name="source-detail" :title="$tc('ld-vectura.source.info.title')">
                {{ $tc('ld-vectura.source.info.detail') }}
            </ldd-info-card>

            <mt-card position-identifier="lv-source-detail-base" :title="$tc('ld-vectura.general.cardBase')">
                <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
                    <mt-text-field
                        v-model="entity.name"
                        name="name"
                        :label="$tc('ld-vectura.source.labelName')"
                        :placeholder="$tc('ld-vectura.source.placeholderName')"
                        :help-text="$tc('ld-vectura.source.helpName')"
                        :error="entityNameError"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <mt-select
                        v-model="entity.type"
                        name="type"
                        :options="typeOptions"
                        :label="$tc('ld-vectura.source.labelType')"
                        :help-text="$tc('ld-vectura.source.helpType')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-text-field
                        v-model="entity.cutoff"
                        name="cutoff"
                        :label="$tc('ld-vectura.source.labelCutoff')"
                        :placeholder="$tc('ld-vectura.source.placeholderCutoff')"
                        :help-text="$tc('ld-vectura.source.helpCutoff')"
                        :error="cutoffError"
                        :disabled="!canEdit || undefined"
                    />
                </sw-container>
                <mt-switch
                    v-model="entity.isDefault"
                    name="isDefault"
                    bordered
                    :label="$tc('ld-vectura.source.labelIsDefault')"
                    :help-text="$tc('ld-vectura.source.helpIsDefault')"
                    :disabled="!canEdit || undefined"
                />
                <mt-switch
                    v-model="entity.active"
                    name="active"
                    bordered
                    :label="$tc('ld-vectura.source.labelActive')"
                    :help-text="$tc('ld-vectura.source.helpActive')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>

            <mt-card v-if="entity.type === 'internal'" position-identifier="lv-source-detail-pickup" :title="$tc('ld-vectura.source.cardPickup')">
                <mt-textarea
                    v-model="entity.pickupAddress"
                    name="pickupAddress"
                    :label="$tc('ld-vectura.source.labelPickupAddress')"
                    :placeholder="$tc('ld-vectura.source.placeholderPickupAddress')"
                    :help-text="$tc('ld-vectura.source.helpPickupAddress')"
                    :disabled="!canEdit || undefined"
                />
                <p class="ldd-muted">{{ $tc('ld-vectura.source.pickupHint') }}</p>
            </mt-card>

            <mt-card v-if="entity.type === 'supplier'" position-identifier="lv-source-detail-supplier" :title="$tc('ld-vectura.source.cardSupplier')">
                <sw-entity-single-select
                    v-if="hasLieferLotse"
                    v-model:value="entity.supplierId"
                    entity="ld_supplier"
                    label-property="name"
                    :label="$tc('ld-vectura.source.labelSupplier')"
                    :placeholder="$tc('ld-vectura.source.placeholderSupplier')"
                    :help-text="$tc('ld-vectura.source.helpSupplier')"
                    :disabled="!canEdit || undefined"
                    @update:value="onSupplierChange"
                />
                <mt-banner v-else variant="info" icon="regular-info-circle" :title="$tc('ld-vectura.source.noLieferLotseTitle')">
                    {{ $tc('ld-vectura.source.noLieferLotseText') }}
                </mt-banner>
            </mt-card>

            <mt-card position-identifier="lv-source-detail-carriers" :title="$tc('ld-vectura.source.labelCarriers')">
                <sw-entity-multi-select
                    :entity-collection="entity.carriers"
                    :label="$tc('ld-vectura.source.labelCarriers')"
                    :placeholder="$tc('ld-vectura.source.placeholderCarriers')"
                    :help-text="$tc('ld-vectura.source.helpCarriers')"
                    :disabled="!canEdit || undefined"
                    @update:entity-collection="entity.carriers = $event"
                />
                <mt-textarea
                    v-model="entity.notes"
                    name="notes"
                    :label="$tc('ld-vectura.general.labelNotes')"
                    :help-text="$tc('ld-vectura.source.helpNotes')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>
        </template>

        <template v-else-if="active === 'transit'">
            <ldd-info-card name="source-transit" :title="$tc('ld-vectura.source.transit.infoTitle')">
                {{ $tc('ld-vectura.source.transit.infoText') }}
            </ldd-info-card>

            <mt-card position-identifier="lv-source-detail-transit" :title="$tc('ld-vectura.source.transit.title')">
                <sw-empty-state
                    v-if="!transitRows.length"
                    :title="$tc('ld-vectura.source.transit.noZonesTitle')"
                    :subline="$tc('ld-vectura.source.transit.noZonesText')"
                    icon="regular-map-marker"
                    :absolute="false"
                >
                    <template #actions>
                        <mt-button variant="primary" @click="$router.push({ name: 'ld.vectura.zoneCreate' })">
                            {{ $tc('ld-vectura.zone.buttonAdd') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <table v-else class="lv-transit">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-vectura.source.transit.columnZone') }}</th>
                            <th class="is--number">{{ $tc('ld-vectura.source.transit.columnMin') }}</th>
                            <th class="is--number">{{ $tc('ld-vectura.source.transit.columnMax') }}</th>
                            <th>{{ $tc('ld-vectura.source.transit.columnPreview') }}</th>
                            <th class="is--action"><span class="ldd-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in transitRows" :key="row.zoneId" :class="{ 'is--inactive': !row.active }">
                            <td>
                                <b>{{ row.name }}</b>
                                <small v-if="!row.active" class="ldd-muted"> · {{ $tc('ldd-design.states.off') }}</small>
                            </td>
                            <td class="is--number">
                                <mt-number-field
                                    v-model="row.min"
                                    number-type="int"
                                    :min="0"
                                    :max="60"
                                    :aria-label="$tc('ld-vectura.source.transit.columnMin') + ' ' + row.name"
                                    :disabled="!canEdit || undefined"
                                />
                            </td>
                            <td class="is--number">
                                <mt-number-field
                                    v-model="row.max"
                                    number-type="int"
                                    :min="0"
                                    :max="60"
                                    :aria-label="$tc('ld-vectura.source.transit.columnMax') + ' ' + row.name"
                                    :error="row.error"
                                    :disabled="!canEdit || undefined"
                                />
                            </td>
                            <td class="ldd-muted">{{ preview(row) }}</td>
                            <td class="is--action">
                                <button
                                    v-if="canEdit && (row.min !== null || row.max !== null)"
                                    v-tooltip="$tc('ld-vectura.source.transit.clear')"
                                    type="button"
                                    class="lv-transit__clear"
                                    :aria-label="$tc('ld-vectura.source.transit.clear') + ' ' + row.name"
                                    @click="clearRow(row)"
                                >
                                    <mt-icon name="regular-times-s" size="14px" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </mt-card>
        </template>

        <template v-else-if="active === 'schedule'">
            <ldd-info-card name="source-schedule" :title="$tc('ld-vectura.source.schedule.infoTitle')">
                {{ $tc('ld-vectura.source.schedule.infoText') }}
            </ldd-info-card>

            <mt-banner v-if="profilesChanged" variant="attention" icon="regular-exclamation-triangle">
                {{ $tc('ld-vectura.source.schedule.unsaved') }}
            </mt-banner>

            <mt-card position-identifier="lv-source-detail-calendar" :title="$tc('ld-vectura.source.schedule.calendarTitle')">
                <sw-entity-single-select
                    v-model:value="entity.calendarId"
                    entity="ld_vectura_calendar"
                    label-property="name"
                    :label="$tc('ld-vectura.source.schedule.labelCalendar')"
                    :placeholder="$tc('ld-vectura.source.schedule.placeholderCalendar')"
                    :help-text="$tc('ld-vectura.source.schedule.helpCalendar')"
                    :disabled="!canEdit || undefined"
                />
                <p v-if="!entity.calendarId" class="ldd-muted">{{ $tc('ld-vectura.source.schedule.noCalendarHint') }}</p>
                <div class="lv-source-detail__links">
                    <router-link v-if="entity.calendarId" :to="{ name: 'ld.vectura.calendarDetail', params: { id: entity.calendarId } }">
                        <mt-icon name="regular-calendar" size="14px" /> {{ $tc('ld-vectura.source.schedule.openCalendar') }}
                    </router-link>
                    <router-link v-else-if="acl.can('ld_vectura.creator')" :to="{ name: 'ld.vectura.calendarCreate' }">
                        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-vectura.calendar.buttonAdd') }}
                    </router-link>
                    <router-link v-if="!isNew" :to="{ name: 'ld.vectura.schedule', query: { sourceId: entity.id } }">
                        <mt-icon name="regular-clock" size="14px" /> {{ $tc('ld-vectura.source.schedule.openSimulator') }}
                    </router-link>
                </div>
            </mt-card>

            <lv-source-profiles
                :source="entity"
                :can-edit="canEdit"
                :fallback-cutoff="entity.cutoff || '11:30'"
                @changed="profilesChanged = true"
            />
        </template>
    </template>
</ldd-detail-page>`,

    mixins: [detailPage({
        entity: 'ld_vectura_source',
        idProp: 'sourceId',
        indexRoute: 'ld.vectura.source',
        detailRoute: 'ld.vectura.sourceDetail',
        headline: 'ld-vectura.source.newTitle',
        associations: ['carriers', 'productionProfiles', 'calendar'],
        defaults: { active: true, isDefault: false, type: 'internal', transitDays: {} },
        tabs: ['base', 'transit', 'schedule'],
    })],

    props: {
        sourceId: { type: String, required: false, default: null },
    },

    data() {
        return { transitRows: [], zonesLoaded: false, cutoffError: null, profilesChanged: false };
    },

    computed: {
        status() {
            if (!this.entity) {
                return null;
            }
            const { state, key } = sourceState(this.entity);
            return { state, label: this.$tc(key) };
        },

        hasLieferLotse() {
            return Shopware.EntityDefinition.has('ld_supplier');
        },

        carriers() {
            return [...(this.entity?.carriers ?? [])];
        },

        typeOptions() {
            return SOURCE_TYPES.map((type) => ({ value: type, label: this.$tc(`ld-vectura.source.types.${type}`) }));
        },

        activeProfileCount() {
            return [...(this.entity?.productionProfiles ?? [])].filter((profile) => profile.active).length;
        },

        transitCount() {
            return this.transitRows.filter((row) => row.min !== null || row.max !== null).length;
        },

        tabItems() {
            const label = (name) => this.$tc(`ld-vectura.source.tabs.${name}`);

            return [
                { name: 'base', label: label('base'), icon: 'regular-file-text' },
                {
                    name: 'transit',
                    label: label('transit'),
                    icon: 'regular-history',
                    count: this.transitCount,
                    warn: this.transitCount === 0,
                    warnText: this.$tc('ld-vectura.source.transit.warnEmpty'),
                },
                {
                    name: 'schedule',
                    label: label('schedule'),
                    icon: 'regular-clock',
                    count: this.activeProfileCount,
                    warn: this.activeProfileCount === 0,
                    warnText: this.$tc('ld-vectura.source.schedule.warnNoProfile'),
                },
            ];
        },
    },

    methods: {
        afterLoad() {
            this.cutoffError = null;
            this.profilesChanged = false;
            this.loadZones();
        },

        async loadZones() {
            const criteria = new Criteria(1, 100);
            criteria.addSorting(Criteria.sort('priority', 'DESC'));
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            let zones = [];
            this.zonesLoaded = false;
            try {
                zones = [...await this.repositoryFactory.create('ld_vectura_zone').search(criteria)];
                this.zonesLoaded = true;
            } catch {
                zones = [];
            }

            const stored = this.entity.transitDays ?? {};
            this.transitRows = zones.map((zone) => ({
                zoneId: zone.id,
                name: zone.name,
                active: zone.active,
                min: Number.isInteger(stored[zone.id]?.min) ? stored[zone.id].min : null,
                max: Number.isInteger(stored[zone.id]?.max) ? stored[zone.id].max : null,
                error: null,
            }));
        },

        preview(row) {
            if (row.min === null && row.max === null) {
                return this.$tc('ld-vectura.source.transit.notSet');
            }
            const min = row.min ?? row.max;
            const max = row.max ?? row.min;
            if (min > max) {
                return '–';
            }
            if (min === max) {
                return this.$tc('ld-vectura.source.transit.previewExact', { days: min }, min);
            }

            return this.$tc('ld-vectura.source.transit.previewRange', { min, max }, max);
        },

        clearRow(row) {
            row.min = null;
            row.max = null;
            row.error = null;
        },

        onSupplierChange(id, item) {
            if (id && item && !this.entity.name) {
                this.entity.name = item.name;
            }
        },

        beforeSave() {
            const cutoff = (this.entity.cutoff ?? '').trim();
            this.entity.cutoff = cutoff || null;
            this.cutoffError = isValidCutoff(cutoff) ? null : { detail: this.$tc('ld-vectura.source.errorCutoff') };

            let transitOk = true;
            const transitDays = {};
            this.transitRows.forEach((row) => {
                row.error = null;
                if (row.min === null && row.max === null) {
                    return;
                }
                const min = row.min ?? row.max;
                const max = row.max ?? row.min;
                if (min > max) {
                    row.error = { detail: this.$tc('ld-vectura.source.transit.errorRange') };
                    transitOk = false;
                    return;
                }
                transitDays[row.zoneId] = { min, max };
            });

            // Laufzeiten gelöschter Zonen bleiben nicht stehen; ohne geladene Zonen bleibt der gespeicherte Stand
            if (this.zonesLoaded) {
                this.entity.transitDays = transitDays;
            }
            if (this.entity.type !== 'supplier') {
                this.entity.supplierId = null;
            }

            if (!transitOk) {
                this.activeTab = 'transit';
            } else if (this.cutoffError) {
                this.activeTab = 'base';
            }

            return transitOk && !this.cutoffError;
        },
    },
};
