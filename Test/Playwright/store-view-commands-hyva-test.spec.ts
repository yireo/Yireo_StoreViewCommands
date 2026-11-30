import {test, defineStoreViewTests} from '@yireo-storeviewcommands/store-view-commands';

/**
 * Runs the store:view:* commands and checks their result in the store switcher of the Hyva theme
 *
 * See store-view-commands-test.spec.ts for Luma
 */
test.describe('Store view commands (Hyva)', function () {
    defineStoreViewTests('hyva');
});
