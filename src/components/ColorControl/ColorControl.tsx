import type { ReactNode } from 'react';
import { Button, ColorPicker, Dropdown, PanelRow } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

import './style.scss';

interface ColorControlProps {
    className?: string;
    label?: ReactNode;
    value?: string;
    onChange: (color: string) => void;
    defaultColor?: string;
    disableAlpha?: boolean;
}

interface ThemeColor {
    color: string;
}

const EMPTY: ThemeColor[] = [];

// A colour swatch that opens a picker with the theme's colours below it. Saves an rgba() string.
const ColorControl = ({ className = '', label = __('Color:', '3d-viewer'), value = '', onChange, defaultColor, disableAlpha = false }: ColorControlProps) => {
    const themeColors: ThemeColor[] = useSelect((select) => (select('core/block-editor') as any)?.getSettings()?.colors || EMPTY, []);

    return (
        <PanelRow className={className}>
            <label className="bPlLabel ">{label}</label>

            <Dropdown
                className="bPlDropdownContainer bPlColor"
                contentClassName="bPlDropdownPopover"
                popoverProps={{ placement: 'top-end' }}
                renderToggle={({ isOpen, onToggle }) => (
                    <>
                        <div className="bPlColorButtonContainer">
                            <button type="button" className="bPlColorButton" onClick={onToggle} aria-expanded={isOpen} style={{ backgroundColor: value || 'transparent' }} />
                        </div>

                        {defaultColor && defaultColor != value && <Button className="bPlResetVal" icon="image-rotate" label={__('Reset', '3d-viewer')} onClick={() => onChange(defaultColor)} />}
                    </>
                )}
                renderContent={({ isOpen, onClose }) => (
                    <>
                        <ColorPicker color={value || ''} disableAlpha={disableAlpha} onChangeComplete={(c: any) => onChange(`rgba(${c.rgb.r}, ${c.rgb.g}, ${c.rgb.b}, ${c.rgb.a})`)} />

                        {themeColors.length > 0 && (
                            <div className="bPlThemeColors">
                                {themeColors.map(({ color }) => (
                                    <div key={color} className="bPlColorButtonContainer">
                                        <button type="button" className="bPlColorButton" aria-expanded={isOpen} style={{ backgroundColor: color || 'transparent' }} onClick={() => { onChange(color); onClose(); }} />
                                    </div>
                                ))}
                            </div>
                        )}
                    </>
                )}
            />
        </PanelRow>
    );
};

export default ColorControl;
