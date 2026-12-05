import { useEffect, type RefObject } from 'react';

/**
 * In "Top" mode Woo's zoom trigger sits in the same gallery; push it below the viewer.
 * The default trigger follows --bp3d-viewer-h in CSS; a custom Gallery Trigger Selector gets the same offset inline.
 */
const useProductStyles = (containerRef: RefObject<HTMLElement | null>, position?: string): void => {
    useEffect(() => {
        const el = containerRef.current;
        const gallery = el?.closest('.woocommerce-product-gallery') as HTMLElement | null;
        if (position !== 'top' || !el || !gallery || typeof ResizeObserver === 'undefined') return;

        const selector = (window as any).bp3dBlock?.selectors?.gallery_trigger;
        let trigger: HTMLElement | null = null;
        try {
            trigger = selector ? (gallery.querySelector(selector) || document.querySelector(selector)) : null;
        } catch {
            trigger = null; // invalid selector saved in Settings
        }

        const update = () => {
            const offset = Math.max(0, Math.round(el.getBoundingClientRect().bottom - gallery.getBoundingClientRect().top));
            gallery.style.setProperty('--bp3d-viewer-h', `${offset}px`);
            trigger?.style.setProperty('top', `calc(${offset}px + .875em)`, 'important');
        };
        const observer = new ResizeObserver(update);
        observer.observe(el);
        update();

        return () => observer.disconnect();
    }, [containerRef.current, position]);
};

export default useProductStyles;
