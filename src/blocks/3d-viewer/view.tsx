//eslint-disable-next-line no-unused-vars
import { version } from 'react-dom' // don't remove this line

import './style.scss';
import FrontEnd from './Components/Common/FrontEnd';
import { safeStyleAttributes } from '../../utils/safeStyles';
import jsonParse from '../../utils/jsonParse';
import onViewerReady from '../../utils/onViewerReady';

//@ts-ignore
const { createRoot } = window.ReactDOM;


onViewerReady(() => {
    const blocks = document.querySelectorAll('.wp-block-b3dviewer-modelviewer')

    blocks.forEach(block => {
        // A block with unreadable attributes is skipped, so the others on the page still mount.
        const parsed = jsonParse<Record<string, any>>(block.getAttribute('data-attributes') || '{}');
        if (!parsed) return;
        const attributes = safeStyleAttributes(parsed)

        createRoot(block).render(<FrontEnd attributes={attributes} />);

        block.removeAttribute('data-attributes');

    })
})