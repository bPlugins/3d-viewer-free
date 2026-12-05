// Mirrors BP3D\Helper\Utils::safeStyleAttributes(): style values reach a <style> block, so drop any that could break out.
const UNSAFE_CSS = /[^a-zA-Z0-9#%.,()\s+\-/]|\/\*|url\s*\(|expression\s*\(|image(-set)?\s*\(/i;

export const safeCssUrl = (value: unknown): string => {
    if (typeof value !== 'string' || !value.trim()) return '';
    try {
        const url = new URL(value.trim(), window.location.href);
        return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
    } catch {
        return '';
    }
};

const cleanStyles = (value: any, key = ''): any => {
    if (Array.isArray(value)) return value.map((item) => cleanStyles(item));
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, cleanStyles(v, k)]));
    }
    if (key === 'bgImage') return safeCssUrl(value);
    if (typeof value === 'string' && UNSAFE_CSS.test(value)) return '';
    return value;
};

export const safeStyleAttributes = <T,>(attributes: T): T => {
    if (!attributes || typeof attributes !== 'object') return attributes;
    const { styles, uniqueId } = attributes as any;
    return {
        ...attributes,
        ...(styles && typeof styles === 'object' ? { styles: cleanStyles(styles) } : {}),
        ...(typeof uniqueId === 'string' ? { uniqueId: uniqueId.replace(/[^A-Za-z0-9_-]/g, '') } : {}),
    };
};
