import {test, defineStorefrontTests} from '@yireo-extensionvalidationtools/extension-validation-tools';

/**
 * Checks that the Luma storefront keeps working with this module installed
 *
 * See storefront-hyva-test.spec.ts for Hyva
 */
test.describe('Extension validation tools storefront (Luma)', function () {
    defineStorefrontTests('luma');
});
