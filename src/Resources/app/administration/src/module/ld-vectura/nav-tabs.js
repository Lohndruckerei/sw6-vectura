import { NAV_ITEMS } from './constants';

/**
 * Reiter der Vectura-Bereiche für ldd-page bzw. ldd-entity-list (DESIGN.md 7.29): mit `route` springt der Reiter selbst.
 */
export const navTabs = {
    computed: {
        lvTabs() {
            return NAV_ITEMS.map((item) => ({
                name: item.name,
                label: this.$tc(`ld-vectura.areas.${item.name}.title`),
                icon: item.icon,
                route: item.route,
            }));
        },
    },
};
