import {test, defineStoreViewTests} from '@yireo-storeviewcommands/store-view-commands';

/**
 * Runs the store:view:* commands and checks their result in the store switcher of the Luma theme
 *
 * See store-view-commands-hyva-test.spec.ts for Hyva
 */
test.describe('Store view commands (Luma)', function () {
    defineStoreViewTests('luma');
});
