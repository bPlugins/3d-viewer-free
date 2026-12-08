import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';

import './style.scss';

interface PremiumPanelProps {
    title?: string;
    description?: string;
    pricingUrl: string;
    buttonLabel?: string;
    children?: ReactNode;
}

const crownIcon = (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 544 432">
        <path d="m297 71.2c9.2-7.3 15-18.6 15-31.2 0-22.1-17.9-40-40-40-22.1 0-40 17.9-40 40 0 12.6 5.9 23.9 15 31.2l-68.4 107.6c-10 15.7-31.3 19.6-46.2 8.4l-59.5-44.5c4.5-6.4 7.1-14.3 7.1-22.7 0-22.1-17.9-40-40-40-22.1 0-40 17.9-40 40 0 21.8 17.5 39.6 39.2 40l32.6 217.5c4.7 31.3 31.6 54.5 63.3 54.5h273.8c31.7 0 58.6-23.2 63.3-54.5l32.6-217.5c21.7-0.4 39.2-18.2 39.2-40 0-22.1-17.9-40-40-40-22.1 0-40 17.9-40 40 0 8.4 2.6 16.3 7.1 22.7l-59.4 44.6c-14.9 11.2-36.2 7.3-46.2-8.4z" />
    </svg>
);

// Upsell card: names Pro-only features and links to the Pricing tab.
const PremiumPanel = ({ title, description, pricingUrl, buttonLabel = __('Get Pro', '3d-viewer'), children }: PremiumPanelProps) => (
    <div className="bPlPremiumPanel">
        <div className="icon">{crownIcon}</div>

        {title && <h3>{title}</h3>}

        {description && <p>{description}</p>}

        {children}

        <a href={pricingUrl} target="_blank" rel="noopener noreferrer" className="bPlButton variant-secondary size-medium">
            {crownIcon} {buttonLabel}
        </a>
    </div>
);

export default PremiumPanel;
