import {test, defineStorefrontTests} from '@yireo-extensionvalidationtools/extension-validation-tools';

/**
 * Checks that the Hyva storefront keeps working with this module installed
 *
 * See storefront-test.spec.ts for Luma
 */
test.describe('Extension validation tools storefront (Hyva)', function () {
    defineStorefrontTests('hyva');
});
