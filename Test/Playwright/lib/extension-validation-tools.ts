import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export type Theme = 'luma' | 'hyva';

export type CatalogPages = { categoryUrl: string, productUrl: string };

/**
 * Luma sample data (magento/sample-data) and Loki sample data (loki-checkout/magento2-sample-data)
 */
export const sampleCatalogs: CatalogPages[] = [
    {categoryUrl: '/gear/watches.html', productUrl: '/didi-sport-watch.html'},
    {categoryUrl: '/sample-data.html', productUrl: '/loki-sample-mjolnir.html'},
];

const token = () => process.env.TEST_TOKEN;

const magentoRoot = () => process.env.MAGENTO_ROOT || '/tmp/magento';

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot() + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot(), phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot()});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time
 */
export async function configureStore(page: Page, theme: Theme, payload: Record<string, any> = {}) {
    const requestData = theme === 'hyva' ? {...payload, theme: HYVA_THEME} : payload;
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify(requestData)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [...(data.error ? [String(data.error)] : []), ...(data.result?.theme?.errors ?? [])];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

/**
 * Open a storefront page and fail on a non-200 response or on uncaught JavaScript errors
 */
export async function expectPageRenders(page: Page, url: string) {
    const pageErrors: string[] = [];
    page.on('pageerror', error => pageErrors.push(error.message));

    const response = await page.goto(url, {waitUntil: 'load'});
    expect(response?.status(), url).toBe(200);
    await expect(page.locator('body')).toBeVisible();
    await expect(page.locator('footer').first()).toBeAttached();
    expect(pageErrors, `JavaScript errors on ${url}`).toEqual([]);
}

async function getSampleCatalog(page: Page): Promise<CatalogPages> {
    for (const catalog of sampleCatalogs) {
        const response = await page.request.get(catalog.productUrl);
        if (response.status() === 200) {
            return catalog;
        }
    }

    test.skip(true, 'No sample data with category and product pages is available');
    throw new Error('Unreachable');
}

/**
 * Scenarios shared by the Luma and Hyva spec files
 *
 * The module only adds CLI commands, so these tests verify that the module (and running its commands) leaves the
 * storefront intact
 */
export function defineStorefrontTests(theme: Theme) {
    test.beforeEach(async function ({page}) {
        await configureStore(page, theme);
    });

    test('renders the homepage', async function ({page}) {
        await expectPageRenders(page, '/');
    });

    test('renders a category page and a product page', async function ({page}) {
        const catalog = await getSampleCatalog(page);

        await expectPageRenders(page, catalog.categoryUrl);
        await expect(page.locator('.product-item-link').first()).toBeVisible();

        await expectPageRenders(page, catalog.productUrl);
        await expect(page.locator('h1').first()).not.toBeEmpty();
    });

    test('keeps rendering the storefront after running version_match', async function ({page}) {
        const result = runMagento([
            'yireo_extension_validate:version_match',
            magentoRoot() + '/vendor/yireo/magento2-extension-validation-tools/composer.json',
        ]);
        expect(result.output).not.toContain('should be an existing composer.json file');
        expect(result.output).not.toMatch(/Exception|Fatal error/);
        for (const line of result.output.split('\n').filter(line => line.trim() !== '')) {
            expect(line, result.output).toMatch(/^ERROR: "[^"]+(:[^"]+)?" (is not found in project|does not match required version)/);
        }

        await expectPageRenders(page, '/');
    });
}
