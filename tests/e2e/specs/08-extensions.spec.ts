import { test, expect, expectNoFatal } from '../fixtures';

/**
 * The Extensions tab of Help & Demos lists the static catalogue in public/extensions.php.
 */
test.describe('Extensions tab', () => {
    test('lists the catalogue with links out', async ({ page, admin }) => {
        await admin.visitAdminPage('edit.php', 'post_type=bp3d-model-viewer&page=3d-viewer');
        await expectNoFatal(page);
        await page.evaluate(() => {
            window.location.hash = '#/extensions';
        });

        await expect(page.locator('.bp3d-dash-hero--extensions')).toBeVisible({ timeout: 20_000 });

        const card = page.getByText('3D Product Configurator for WooCommerce').first();
        await expect(card).toBeVisible();
        await expect(
            page.locator('a[href^="https://bplugins.com/products/woocommerce-3d-model-viewer"]').first()
        ).toBeAttached();
        await expect(page.getByText('Cloud Storage').first()).toBeVisible();
        await expect(page.locator('.bp3d-dash-extcard__pro')).toHaveCount(2);
    });

    test('has no separate extensions manager page', async ({ page, admin }) => {
        await admin.visitAdminPage('edit.php', 'post_type=bp3d-model-viewer');
        await expect(page.locator('#adminmenu a[href*="bpem-"]')).toHaveCount(0);
    });
});
