const FILE = 'model-viewer.latest.min.js';

/**
 * Loads model-viewer into the document a block renders in, after that page has loaded (so after its import map).
 * The editor canvas iframe usually has it already; a non-iframed editor (widgets, older WordPress) does not.
 */
export const ensureModelViewer = (doc: Document | null | undefined): void => {
    const win = doc?.defaultView as (Window & typeof globalThis) | null | undefined;
    if (!doc || !win?.customElements || win.customElements.get('model-viewer')) return;
    if (doc.querySelector(`script[src*="${FILE}"]`)) return;

    const src: string | undefined = (window as any).bp3dBlock?.modelViewerSrc;
    if (!src) return;

    const script = doc.createElement('script');
    script.type = 'module';
    script.id = 'bp3d-lib-model-viewer-js';
    script.src = src;
    (doc.head || doc.documentElement).appendChild(script);
};
