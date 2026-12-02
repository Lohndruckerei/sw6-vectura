const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;
const { mapPropertyErrors } = Shopware.Component.getComponentHelper();

/**
 * Gemeinsames Verhalten der Vectura-Detailseiten: laden, neu anlegen, speichern, Fehlertexte, Reiter in der Adresse
 * (DESIGN 7.4). Die Seite hält den Datensatz in `entity` und kann `afterLoad()` und `beforeSave()` (false = abbrechen)
 * ergänzen.
 *
 * detailPage({ entity, idProp, indexRoute, detailRoute, headline, associations, defaults, tabs })
 */
export default function detailPage(options) {
    const tabs = options.tabs ?? ['base'];

    return {
        inject: ['repositoryFactory', 'acl'],

        mixins: [Mixin.getByName('notification'), Mixin.getByName('lv-design')],

        shortcuts: {
            'SYSTEMKEY+S': 'onSave',
            ESCAPE: 'onCancel',
        },

        props: {
            tab: { type: String, required: false, default: null },
        },

        data() {
            return {
                entity: null,
                isLoading: false,
                isSaveSuccessful: false,
                activeTab: tabs.includes(this.tab) ? this.tab : tabs[0],
            };
        },

        metaInfo() {
            return { title: this.$createTitle(this.pageTitle) };
        },

        computed: {
            recordId() {
                return this[options.idProp] ?? null;
            },

            repository() {
                return this.repositoryFactory.create(options.entity);
            },

            ready() {
                return this.entity !== null;
            },

            isNew() {
                return this.recordId === null;
            },

            canEdit() {
                return this.acl.can(this.isNew ? 'ld_vectura.creator' : 'ld_vectura.editor');
            },

            pageTitle() {
                if (this.entity?.name) {
                    return this.entity.name;
                }

                // bestehender Datensatz: beim Laden keinen „Neu …“-Titel zeigen
                return this.isNew ? this.$tc(options.headline) : '';
            },

            ...mapPropertyErrors('entity', ['name', 'code']),
        },

        watch: {
            recordId() {
                this.load();
            },

            tab(value) {
                this.activeTab = tabs.includes(value) ? value : tabs[0];
            },

            activeTab(value) {
                if (!this.isNew && this.tab !== value && !(this.tab === null && value === tabs[0])) {
                    this.$router.replace({
                        name: options.detailRoute,
                        params: { id: this.recordId, tab: value === tabs[0] ? undefined : value },
                    });
                }
            },
        },

        created() {
            this.load();
        },

        methods: {
            criteria() {
                const criteria = new Criteria(1, 1);
                (options.associations ?? []).forEach((association) => criteria.addAssociation(association));

                return criteria;
            },

            async load() {
                if (this.isNew) {
                    const entity = this.repository.create(Shopware.Context.api);
                    Object.assign(entity, JSON.parse(JSON.stringify(options.defaults ?? {})));
                    this.entity = entity;
                    this.afterLoad?.();
                    return;
                }

                this.isLoading = true;
                try {
                    this.entity = await this.repository.get(this.recordId, Shopware.Context.api, this.criteria());
                    this.afterLoad?.();
                } catch {
                    this.createNotificationError({ message: this.$tc('global.notification.notificationLoadingDataErrorMessage') });
                } finally {
                    this.isLoading = false;
                }
            },

            async onSave() {
                if (!this.canEdit || this.isLoading) {
                    return;
                }
                if (this.beforeSave && this.beforeSave() === false) {
                    this.createNotificationError({ message: this.$tc('ld-vectura.general.errorCheckFields') });
                    return;
                }

                this.isLoading = true;
                try {
                    await this.repository.save(this.entity, Shopware.Context.api);
                    this.isSaveSuccessful = true;

                    if (this.isNew) {
                        this.$router.push({ name: options.detailRoute, params: { id: this.entity.id } });
                        return;
                    }

                    this.isLoading = false;
                    await this.load();
                } catch (exception) {
                    this.createNotificationError({ message: this.saveErrorMessage(exception) });
                } finally {
                    this.isLoading = false;
                }
            },

            saveErrorMessage(exception) {
                const errors = exception?.response?.data?.errors ?? [];
                if (errors.some((error) => String(error?.detail ?? '').includes('uniq.'))) {
                    return this.$tc(options.duplicateMessage ?? 'ld-vectura.general.errorDuplicate');
                }
                if (exception?.response?.status === 403) {
                    return this.$tc('ld-vectura.general.errorForbidden');
                }

                return this.$tc('global.notification.notificationSaveErrorMessageRequiredFieldsInvalid');
            },

            onCancel() {
                this.$router.push({ name: options.indexRoute });
            },
        },
    };
}
