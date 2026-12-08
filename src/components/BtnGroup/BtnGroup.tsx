import type { ReactNode } from 'react';
import { Button, PanelRow } from '@wordpress/components';

interface BtnGroupOption {
    value: string;
    label?: string;
    icon?: any;
    def?: any;
}

interface BtnGroupProps {
    className?: string;
    label?: ReactNode;
    labelPosition?: 'left' | 'top';
    value?: string;
    defaultValue?: string;
    onChange: (value: string, def?: any) => void;
    options: BtnGroupOption[];
    isIcon?: boolean;
    isTextIcon?: boolean;
    size?: 'compact' | 'small' | 'default';
}

const BtnGroup = ({ className = '', label = '', labelPosition = 'left', value, defaultValue = '', onChange, options, isIcon = false, isTextIcon = false, size = 'compact' }: BtnGroupProps) => {
    const buttons = (cls: string) => (
        <div role="group" className={`components-button-group bPlBtnGroup ${cls}`}>
            {Object.values(options).map(({ value: val, icon = '', label: text = '', def = '' }) => {
                const isActive = value === val;

                return (
                    <Button
                        key={val}
                        value={val}
                        label={text}
                        showTooltip={true}
                        tooltipPosition="top"
                        icon={isIcon ? icon : null}
                        variant={isActive ? 'primary' : undefined}
                        aria-pressed={isActive}
                        size={size}
                        onClick={() => onChange(isActive ? defaultValue : val, def && def)}
                    >
                        {isTextIcon ? icon : isIcon ? '' : text}
                    </Button>
                );
            })}
        </div>
    );

    if (!label) return buttons(className);

    return 'left' === labelPosition ? (
        <PanelRow className={className}>
            <label className="bPlLabel ">{label}</label>
            {buttons('')}
        </PanelRow>
    ) : (
        <>
            <label className="bPlLabel mt20 mb5">{label}</label>
            {buttons(className)}
        </>
    );
};

export default BtnGroup;
