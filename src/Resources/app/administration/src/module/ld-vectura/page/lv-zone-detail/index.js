import { invalidZipPatterns, linesToList, listToLines, zoneState } from '../../constants';
import detailPage from '../../detail-page';

/**
 * Zone: Länder und optional PLZ-Bereiche der Lieferanschrift (KONZEPT 4.1).
 */
export default {
    template: `
<lv-detail-page
    icon="regular-map-marker"
    :title="pageTitle"
    :status="status"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span>{{ $tc('ld-vectura.zone.labelPriority') }}: {{ entity.priority }}</span>
        <span v-if="zipList.length">{{ $tc('ld-vectura.zone.zipCount', { count: zipList.length }, zipList.length) }}</span>
        <span v-else>{{ $tc('ld-vectura.zone.wholeCountry') }}</span>
    </template>
    <template #header-chips>
        <lv-chip v-for="country in countries" :key="country.id" color="c1" icon="regular-globe" :label="country.translated?.name || country.name" />
    </template>
    <template #header-stats>
        <span class="lv-header__stat" :class="{ 'is--warn': !countries.length }"><b>{{ countries.length }}</b>{{ $tc('ld-vectura.zone.labelCountries') }}</span>
        <span class="lv-header__stat"><b>{{ zipList.length }}</b>{{ $tc('ld-vectura.zone.labelZipPatterns') }}</span>
        <span class="lv-header__stat"><b>{{ entity.priority }}</b>{{ $tc('ld-vectura.zone.labelPriority') }}</span>
    </template>

    <lv-info-card name="zone-detail" :title="$tc('ld-vectura.zone.info.title')">
        {{ $tc('ld-vectura.zone.info.detail') }}
    </lv-info-card>

    <mt-card position-identifier="lv-zone-detail-base" :title="$tc('ld-vectura.general.cardBase')">
        <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
            <mt-text-field
                v-model="entity.name"
                name="name"
                :label="$tc('ld-vectura.zone.labelName')"
                :placeholder="$tc('ld-vectura.zone.placeholderName')"
                :help-text="$tc('ld-vectura.zone.helpName')"
                :error="entityNameError"
                :disabled="!canEdit || undefined"
                required
            />
            <mt-number-field
                v-model="entity.priority"
                name="priority"
                number-type="int"
                :min="0"
                :max="1000"
                :label="$tc('ld-vectura.zone.labelPriority')"
                :help-text="$tc('ld-vectura.zone.helpPriority')"
                :disabled="!canEdit || undefined"
                required
            />
        </sw-container>
        <mt-switch
            v-model="entity.active"
            name="active"
            bordered
            :label="$tc('ld-vectura.zone.labelActive')"
            :help-text="$tc('ld-vectura.zone.helpActive')"
            :disabled="!canEdit || undefined"
        />
    </mt-card>

    <mt-card position-identifier="lv-zone-detail-area" :title="$tc('ld-vectura.zone.cardArea')">
        <sw-entity-multi-select
            :entity-collection="entity.countries"
            :label="$tc('ld-vectura.zone.labelCountries')"
            :placeholder="$tc('ld-vectura.zone.placeholderCountries')"
            :help-text="$tc('ld-vectura.zone.helpCountries')"
            :disabled="!canEdit || undefined"
            label-property="translated.name"
            @update:entity-collection="entity.countries = $event"
        />
        <mt-textarea
            v-model="zipText"
            name="zipPatterns"
            :label="$tc('ld-vectura.zone.labelZipPatterns')"
            :placeholder="$tc('ld-vectura.zone.placeholderZipPatterns')"
            :help-text="$tc('ld-vectura.zone.helpZipPatterns')"
            :hint="$tc('ld-vectura.zone.hintZipPatterns')"
            :error="zipError"
            :disabled="!canEdit || undefined"
        />
    </mt-card>

    <mt-card position-identifier="lv-zone-detail-notes" :title="$tc('ld-vectura.general.cardNotes')">
        <mt-textarea
            v-model="entity.notes"
            name="notes"
            :label="$tc('ld-vectura.general.labelNotes')"
            :help-text="$tc('ld-vectura.zone.helpNotes')"
            :disabled="!canEdit || undefined"
        />
    </mt-card>
</lv-detail-page>`,

    mixins: [detailPage({
        entity: 'ld_vectura_zone',
        idProp: 'zoneId',
        indexRoute: 'ld.vectura.zone',
        detailRoute: 'ld.vectura.zoneDetail',
        headline: 'ld-vectura.zone.newTitle',
        associations: ['countries'],
        defaults: { active: true, priority: 10, zipPatterns: [] },
    })],

    props: {
        zoneId: { type: String, required: false, default: null },
    },

    data() {
        return { zipText: '', zipError: null };
    },

    computed: {
        status() {
            if (!this.entity) {
                return null;
            }
            const { state, key } = zoneState(this.entity);
            return { state, label: this.$tc(key) };
        },

        countries() {
            return [...(this.entity?.countries ?? [])];
        },

        zipList() {
            return linesToList(this.zipText);
        },
    },

    methods: {
        afterLoad() {
            this.zipText = listToLines(this.entity.zipPatterns);
            this.zipError = null;
        },

        beforeSave() {
            const invalid = invalidZipPatterns(this.zipList);
            if (invalid.length) {
                this.zipError = { detail: this.$tc('ld-vectura.zone.errorZip', { entries: invalid.join(', ') }, 0) };
                return false;
            }
            this.zipError = null;
            this.entity.zipPatterns = this.zipList;

            return true;
        },
    },
};
