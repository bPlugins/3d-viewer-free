// Mounts on DOMContentLoaded, as always. When the page's loader runs the viewer scripts later
// (EnqueueAssets::printLibraryLoader), mounts once they have all run instead.
const onViewerReady = (mount: () => void): void => {
    const w = window as any;

    if (!w.bp3dLazyScripts) {
        document.addEventListener('DOMContentLoaded', mount);
        return;
    }

    if (w.bp3dLazyDone) {
        mount();
    } else {
        window.addEventListener('bp3d:scripts-loaded', mount, { once: true });
    }
};

export default onViewerReady;
