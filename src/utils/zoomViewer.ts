// The zoom buttons work with wheel zoom or mouse control switched off, where the viewers ignore a wheel event.

export const ADVANCED_ZOOM_EVENT = 'bp3d-zoom';

/** model-viewer's zoom() needs camera-controls on and disable-zoom off: lend it both for one update. */
export const zoomModelViewer = async (viewer: any, by: number): Promise<void> => {
    if (!viewer || typeof viewer.zoom !== 'function') return;

    const noControls = !viewer.hasAttribute('camera-controls');
    const noZoom = viewer.hasAttribute('disable-zoom');
    if (!noControls && !noZoom) {
        viewer.zoom(by);
        return;
    }

    if (noControls) viewer.setAttribute('camera-controls', '');
    if (noZoom) viewer.removeAttribute('disable-zoom');
    try {
        await viewer.updateComplete;
        viewer.zoom(by);
    } finally {
        if (noControls) viewer.removeAttribute('camera-controls');
        if (noZoom) viewer.setAttribute('disable-zoom', '');
    }
};

/** The Advanced viewer listens for this on its own box (Basic3DViewer) and moves the camera itself. */
export const zoomAdvancedViewer = (container: ParentNode | null | undefined, by: number): void => {
    container?.querySelector('.online_3d_viewer')?.dispatchEvent(new CustomEvent(ADVANCED_ZOOM_EVENT, { detail: by > 0 ? 0.1 : -0.1 }));
};
