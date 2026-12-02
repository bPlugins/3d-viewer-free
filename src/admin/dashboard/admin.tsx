import './dash/base.scss';
import './dash/dashboard.scss';
import './dash/port.scss';
import './style.scss';
import { createRoot } from '@wordpress/element';
// @ts-ignore -- untyped JS component from bpl-tools.
import DealPage from '../../../../bpl-tools/Admin/DealPage';
import App from './Components/App';
import { dashboardInfo, dealPageInfo } from './utils/data';

// Reads the JSON printed on the container and renders into it; a broken payload still renders, with defaults.
const mount = (id: string, render: (info: any) => JSX.Element) => {
  const el = document.getElementById(id);

  // Freemius opt-in/licence screens render on these pages in place of the container.
  if (!el) {
    return;
  }

  let info: any = {};
  try {
    info = JSON.parse(el.dataset.info || '{}');
  } catch (_e) {
    // Defaults below.
  }

  createRoot(el).render(render(info));
};

document.addEventListener('DOMContentLoaded', () => {
  mount('bp3dAdminDashboard', (info) => <App {...dashboardInfo(info)} />);

  // The sale page (inc/Deal.php), shown under its own submenu while a sale runs.
  mount('bp3dDeal', (info) => <DealPage {...dealPageInfo(info)} />);
});
