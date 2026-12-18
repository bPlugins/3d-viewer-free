import './scss/themes/themes.scss';
import './scss/themes/common.scss';
import '../blocks/3d-viewer/style.scss';
import FrontEnd, { FrontEndAttributes } from './Components/FrontEnd';
import manageIncompatibleTheme from '../utils/manageIncompatibleTheme';
import './elementor';
import jsonParse from '../utils/jsonParse';
import { safeStyleAttributes } from '../utils/safeStyles';
import onViewerReady from '../utils/onViewerReady';

const { createRoot } = (window as any).ReactDOM;

declare global {
    interface Window {
        bp3dRendered?: boolean;
    }
}

setTimeout(() => {
    const backupModels = document.querySelectorAll('.bp3d_backup_view') as NodeListOf<HTMLElement>;
    if (backupModels.length > 0) {
        backupModels.forEach((element: HTMLElement) => {
            if (element) {
                element.style.display = 'block';
            }
        });
    }
}, 5000);

/**
 * Frontend entry point.
 * Renders all 3D viewer blocks on the page based on their placement type.
 */
onViewerReady(function () {
    const models = document.querySelectorAll<HTMLElement>('.modelViewerBlock:not(.elementor)');

    if (window.bp3dRendered) {
        return;
    }
    window.bp3dRendered = true;

    models.forEach((dom) => {
        const dataset = { ...dom.dataset };
        setTimeout(() => {
            Object.keys(dom.dataset).forEach((key) => delete dom.dataset[key]);
        }, 10);

        const attributes = safeStyleAttributes(jsonParse<FrontEndAttributes>(dataset.attributes));
        if (!attributes) return;

        const { is_not_compatible, placement } = attributes;

        if (placement === 'product-gallery') {
            if (is_not_compatible) {
                manageIncompatibleTheme(attributes);
            } else {
                const root = createRoot(dom);
                root.render(<FrontEnd attributes={attributes} />);
            }
        } else if (placement === 'product-gallery-inline') {
            const root = createRoot(dom);
            root.render(<FrontEnd attributes={attributes} />);
        } else if (placement === 'shortcode') {
            const root = createRoot(dom);
            root.render(<FrontEnd attributes={attributes} />);
        }
    });
});
