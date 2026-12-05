//eslint-disable-next-line no-unused-vars
import { version } from 'react-dom' // don't remove this line

import './style.scss';
import FrontEnd from './Components/Common/FrontEnd';
import { safeStyleAttributes } from '../../utils/safeStyles';

//@ts-ignore
const { createRoot } = window.ReactDOM;


document.addEventListener('DOMContentLoaded', () => {
    const blocks = document.querySelectorAll('.wp-block-b3dviewer-modelviewer')

    blocks.forEach(block => {
        const attributes = safeStyleAttributes(JSON.parse(block.getAttribute('data-attributes') || '{}'))

        createRoot(block).render(<FrontEnd attributes={attributes} />);

        block.removeAttribute('data-attributes');

    })
})