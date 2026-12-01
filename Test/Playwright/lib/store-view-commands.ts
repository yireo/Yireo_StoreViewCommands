import {test, expect, Locator, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export const PRODUCT_SKU = 'yireo-store-view-commands-product';

export const PRODUCT_NAME = 'Yireo StoreViewCommands Product';

export type Theme = 'luma' | 'hyva';

export type StoreViewDetails = { id: number, code: string, name: string, active: boolean };

const token = () => process.env.TEST_TOKEN;

export const uniqueCode = (prefix: string): string =>
    `${prefix}_${Date.now().toString(36)}${Math.floor(Math.random() * 1000)}`;

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

function cleanCaches() {
    const result = runMagento(['cache:clean', 'config', 'full_page', 'layout', 'block_html']);
    expect(result.status, result.output).toBe(0);
}

export function createStoreView(code: string, name: string, flags: string[] = []): number {
    const result = runMagento(['store:view:create', code, name, '1', ...flags.map(flag => '--' + flag)]);
    expect(result.status, result.output).toBe(0);
    const match = result.output.match(/Created store view "([^"]+)" with ID (\d+)/);
    expect(match, result.output).not.toBeNull();
    expect(match![1]).toBe(code);
    cleanCaches();

    return Number(match![2]);
}

export function updateStoreView(identifier: string, code: string, name: string): number {
    const result = runMagento(['store:view:update', identifier, code, name, '1']);
    expect(result.status, result.output).toBe(0);
    const match = result.output.match(/Updated store view "([^"]+)" with ID (\d+)/);
    expect(match, result.output).not.toBeNull();
    expect(match![1]).toBe(code);
    cleanCaches();

    return Number(match![2]);
}

export function detailStoreView(identifier: string): StoreViewDetails {
    const result = runMagento(['store:view:detail', identifier]);
    expect(result.status, result.output).toBe(0);
    const value = (label: string): string => {
        const match = result.output.match(new RegExp(`^${label}: (.*)$`, 'm'));
        expect(match, result.output).not.toBeNull();
        return match![1].trim();
    };

    return {
        id: Number(value('Store View ID')),
        code: value('Store View Code'),
        name: value('Store View Name'),
        active: value('Active') === 'yes',
    };
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time. The theme
 * is set on the default scope, so that new store views inherit it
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

    const errors: string[] = [
        ...(data.error ? [String(data.error)] : []),
        ...(data.result?.theme?.errors ?? []),
        ...(data.result?.storeViews?.errors ?? []),
        ...(data.result?.product?.errors ?? []),
    ];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

const switcherSelectors: Record<Theme, { root: string, current: string }> = {
    luma: {root: '#switcher-language', current: '#switcher-language .switcher-trigger'},
    hyva: {root: '[x-data="initLanguageSwitcher"]', current: '[x-data="initLanguageSwitcher"] button'},
};

export const currentStoreView = (page: Page, theme: Theme): Locator =>
    page.locator(switcherSelectors[theme].current);

export const storeViewOption = (page: Page, theme: Theme, code: string): Locator =>
    page.locator(`${switcherSelectors[theme].root} a[href*="/___store/${code}/"]`);

export async function gotoStoreView(page: Page, code?: string, path = '/') {
    const response = await page.goto(code ? `${path}?___store=${code}` : path);
    expect(response?.status()).toBe(200);
}

/**
 * Scenarios shared by the Luma and Hyva spec files: Only the store switcher markup differs between both themes
 */
export function defineStoreViewTests(theme: Theme) {
    let storeCodes: string[] = [];

    test.beforeEach(async function ({page}) {
        storeCodes = [];
        await configureStore(page, theme);
    });

    test.afterEach(async function ({page}) {
        if (storeCodes.length > 0) {
            await configureStore(page, theme, {removeStoreViews: storeCodes});
        }
    });

    test('shows a created store view in the store switcher', async function ({page}) {
        const code = uniqueCode('svc_new');
        storeCodes.push(code);
        const storeId = createStoreView(code, 'Created View');

        const details = detailStoreView(code);
        expect(details).toEqual({id: storeId, code, name: 'Created View', active: true});

        await gotoStoreView(page);
        await expect(storeViewOption(page, theme, code)).toHaveCount(1);
        await expect(storeViewOption(page, theme, code)).toContainText(details.name);

        await gotoStoreView(page, code);
        await expect(currentStoreView(page, theme)).toContainText(details.name);
        await expect(storeViewOption(page, theme, code)).toHaveCount(0);
    });

    test('hides an inactive store view', async function ({page}) {
        const code = uniqueCode('svc_off');
        const activeCode = uniqueCode('svc_on');
        storeCodes.push(code, activeCode);
        createStoreView(activeCode, 'Active View');
        createStoreView(code, 'Inactive View', ['inactive']);
        expect(detailStoreView(code).active).toBe(false);

        await gotoStoreView(page);
        await expect(storeViewOption(page, theme, activeCode)).toHaveCount(1);
        await expect(storeViewOption(page, theme, code)).toHaveCount(0);
        await expect(page.locator('body')).not.toContainText('Inactive View');

        await gotoStoreView(page, code);
        await expect(currentStoreView(page, theme)).toContainText(detailStoreView('default').name);
    });

    test('shows the new code and name of an updated store view', async function ({page}) {
        const oldCode = uniqueCode('svc_old');
        const newCode = uniqueCode('svc_upd');
        storeCodes.push(oldCode, newCode);
        const storeId = createStoreView(oldCode, 'Before Update');

        expect(updateStoreView(String(storeId), newCode, 'After Update')).toBe(storeId);

        await gotoStoreView(page);
        await expect(storeViewOption(page, theme, oldCode)).toHaveCount(0);
        await expect(storeViewOption(page, theme, newCode)).toContainText('After Update');
        await expect(page.locator('body')).not.toContainText('Before Update');

        await gotoStoreView(page, newCode);
        await expect(currentStoreView(page, theme)).toContainText('After Update');

        await page.context().clearCookies();
        await gotoStoreView(page, oldCode);
        await expect(currentStoreView(page, theme)).toContainText(detailStoreView('default').name);
    });

    test('renders a store view name with HTML tags as plain text', async function ({page}) {
        const code = uniqueCode('svc_tag');
        storeCodes.push(code);
        createStoreView(code, '<b>Tagged</b> <img src=x onerror=alert(1)>View');
        expect(detailStoreView(code).name).toBe('Tagged View');

        await gotoStoreView(page);
        const option = storeViewOption(page, theme, code);
        await expect(option).toHaveText(/^\s*Tagged View\s*$/);
        await expect(option.locator('b, img')).toHaveCount(0);
    });

    test('opens a product page in a created store view', async function ({page}) {
        await configureStore(page, theme, {product: {sku: PRODUCT_SKU, name: PRODUCT_NAME}});
        const code = uniqueCode('svc_prd');
        storeCodes.push(code);
        createStoreView(code, 'Product View');

        await gotoStoreView(page, code, `/${PRODUCT_SKU}.html`);
        await expect(page.locator('h1')).toContainText(PRODUCT_NAME);
        await expect(currentStoreView(page, theme)).toContainText('Product View');
    });
}
