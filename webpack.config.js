const defaultConfig = require("@wordpress/scripts/config/webpack.config.js");
const ESLintPlugin = require("eslint-webpack-plugin");

const plugins = defaultConfig.plugins.filter((p) => {
    if (Object.values(p).length === 2 && Object.values(p)?.[1]["filename"] && Object.values(p)?.[1]["filename"] === "[name]-rtl.css") {
        return false;
    }
    return true;
});


const entry = {
    ...defaultConfig.entry(),
    frontend: "./src/public/frontend.tsx", // woocommerce
    dashboard: "./src/admin/dashboard/admin.tsx",
    onboarding: "./src/admin/onboarding/index.tsx",
    admin: "./src/admin/index.ts",
    "admin-preview": "./src/admin/preview/index.tsx",
    "admin-list": "./src/admin/list/index.ts",
    "fluentcart-admin": "./src/integrations/fluentcart/admin.tsx", // remove both fluentcart entries with src/integrations/fluentcart to drop the module
    "fluentcart-storefront": "./src/integrations/fluentcart/storefront.ts",
    "dokan-vendor": "./src/integrations/dokan/index.ts", // Optional Dokan module
};

// Fill in the '3d-viewer' text domain on translation calls that have none (e.g. shared ../bpl-tools code).
const textDomainPlugin = require.resolve("./tools/babel-plugin-text-domain.js");
const rules = defaultConfig.module.rules.map((rule) => {
    if (!Array.isArray(rule.use)) return rule;
    return {
        ...rule,
        use: rule.use.map((use) => (use && typeof use === "object" && /babel-loader/.test(use.loader || "")
            ? { ...use, options: { ...use.options, plugins: [...(use.options?.plugins || []), [textDomainPlugin, { domain: "3d-viewer" }]] } }
            : use)),
    };
});

module.exports = {
    ...defaultConfig,
    module: { ...defaultConfig.module, rules },
    entry,
    plugins: [...plugins, new ESLintPlugin()],
    optimization: {},
};

