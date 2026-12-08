import { __ } from '@wordpress/i18n';

export type Cycle = 'monthly' | 'annual' | 'lifetime';

export interface PlanPrice {
    licenses: number | null;
    monthly?: number | string;
    annual?: number | string;
    lifetime?: number | string;
}

export interface Plan {
    id: number | string;
    name: string;
    title: string;
    description?: string;
    pricing?: PlanPrice[];
}

export interface Product {
    id: number | string;
    public_key?: string;
    title: string;
    icon?: string;
    money_back_period?: number;
    plans?: Plan[];
}

/*
 * Pro plans and prices ship in the bundle, so the Pricing and Feature Comparison tabs make no
 * outside request (wp.org Guideline 7). Update them here when Freemius prices change.
 * Prices are USD; licenses: null means unlimited sites.
 */
export const PRODUCT: Product = {
    id: 8795,
    title: '3D Viewer',
    money_back_period: 14,
    plans: [
        {
            id: 14970,
            name: 'pro',
            title: 'Pro',
            description: 'Included Some Awesome Premium Features.',
            pricing: [
                { licenses: 1, monthly: 5.99, annual: 59.99, lifetime: 179.99 },
                { licenses: 3, monthly: 10.99, annual: 107.99, lifetime: 329.99 },
                { licenses: null, monthly: 39.99, annual: 383.99, lifetime: 699 },
            ],
        },
    ],
};

export const useProduct = (id: number) => ({
    loading: false,
    product: Number(PRODUCT.id) === Number(id) ? PRODUCT : null,
});

export const num = (v: unknown): number => (typeof v === 'number' ? v : parseFloat(String(v)));

export const money = (v: number): string => (Number.isInteger(v) ? String(v) : v.toFixed(2));

/* Yearly vs twelve monthly payments, from the single-site row. */
export const annualSaving = (plan?: Plan): number => {
    const one = plan?.pricing?.find((p) => p.licenses === 1) || plan?.pricing?.[0];
    const monthly = num(one?.monthly) * 12;
    const annual = num(one?.annual);
    return monthly > 0 && annual > 0 ? Math.round(((monthly - annual) / monthly) * 100) : 0;
};

export const cyclesOf = (plan?: Plan): Cycle[] => {
    const one = plan?.pricing?.[0];
    return (['monthly', 'annual', 'lifetime'] as Cycle[]).filter((c) => one && one[c] !== undefined && one[c] !== null);
};

export const cycleLabel = (c: Cycle): string => ({
    monthly: __('Monthly', '3d-viewer'),
    annual: __('Yearly', '3d-viewer'),
    lifetime: __('Lifetime', '3d-viewer'),
}[c]);

/* Freemius' hosted checkout, opened in a new tab: no checkout script or iframe runs inside wp-admin. */
export const checkoutUrl = (product: Product, plan: Plan, licenses: number | null, cycle: Cycle): string => {
    const query = new URLSearchParams({ licenses: licenses === null ? 'unlimited' : String(licenses), billing_cycle: cycle });
    return `https://checkout.freemius.com/product/${encodeURIComponent(String(product.id))}/plan/${encodeURIComponent(String(plan.id))}/?${query}`;
};

const decode = (html: string): string => {
    const el = document.createElement('textarea');
    el.innerHTML = html.replace(/<[^>]+>/g, '');
    return el.value;
};

export const featureText = (title: string): string => decode(title);
