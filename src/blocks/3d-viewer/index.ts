import { registerBlockType } from '@wordpress/blocks';
import { subscribe, select } from '@wordpress/data';

import metadata from "./block.json";
import "./editor.scss";
import Edit from "./Components/Backend/Edit";
import { icon } from '../../icons/icon';
import { ensureModelViewer } from '../../utils/ensureModelViewer';

registerBlockType(metadata, {
  edit: Edit,
  icon: icon,
  save: () => null,
});

// The legacy tdvb/td-viewer block has no loader: give it model-viewer when it renders on the editor page (no canvas iframe).
let waiting = false;
const unsubscribe = subscribe(() => {
  // An iframed canvas gets model-viewer from enqueueBlockAssets: stop listening.
  if (document.querySelector('iframe[name="editor-canvas"]')) return unsubscribe();
  if (waiting || !(select('core/block-editor') as any)?.getGlobalBlockCount?.('tdvb/td-viewer')) return;
  waiting = true;
  setTimeout(() => {
    waiting = false;
    if (document.querySelector('[data-type="tdvb/td-viewer"]')) {
      unsubscribe();
      ensureModelViewer(document);
    }
  }, 300);
});
