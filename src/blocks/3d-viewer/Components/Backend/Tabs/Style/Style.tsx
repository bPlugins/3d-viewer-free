import React from 'react';
import { __ } from '@wordpress/i18n';
import { compose } from '@wordpress/compose';
import { withSelect } from '@wordpress/data';
import { PanelBody, PanelRow } from '@wordpress/components';
import BUnitControl from '../../../../../../components/BUnitControl/BUnitControl';
import ColorControl from '../../../../../../components/ColorControl/ColorControl';
import Device from '../../../../../../components/Device/Device';
import { repairSize } from '../../../../../../utils/deviceSize';
import StyleIcon from '../../../../../../icons/StyleIcon';
import Title from '../../../../../../components/Title';

interface ResponsiveValue {
    desktop?: string;
    tablet?: string;
    mobile?: string;
}

interface StylesConfig {
    width: ResponsiveValue | string;
    height: ResponsiveValue | string;
    bgColor?: string;
    bgImage?: string;
    progressBarColor?: string;
    thumbSize?: string;
    [key: string]: unknown;
}

interface StyleAttributes {
    styles: StylesConfig;
    woo?: boolean;
    currentViewer?: string;
    progressBar?: boolean;
    [key: string]: unknown;
}

interface StyleProps {
    attributes: StyleAttributes;
    setAttributes: (attrs: Record<string, unknown>) => void;
    device: string;
    setOpen: (open: boolean) => void;
}

// Blocks saved before 1.8.9 hold one string for every device; edits always write per-device values.
const perDevice = (value: ResponsiveValue | string | number | undefined): ResponsiveValue => {
    if (value && typeof value === 'object') return repairSize(value);
    const all = typeof value === 'string' || typeof value === 'number' ? String(value) : '';
    return { desktop: all, tablet: all, mobile: all };
};

const Style: React.FC<StyleProps> = ({ attributes, setAttributes, device = 'desktop' }) => {
    const { styles, woo } = attributes;
    const { bgColor } = styles;
    const width = perDevice(styles.width);
    const height = perDevice(styles.height);
    const current = (value: ResponsiveValue) => value[device as keyof ResponsiveValue] || value.desktop || '';

    return (
        <PanelBody className="bPlPanelBody" title={<Title title={__('Style', "3d-viewer")} Icon={StyleIcon} /> as unknown as string}>
            {!woo && (
                <>
                    <BUnitControl
                        labelPosition="left"
                        label={
                            <PanelRow className="gap5">
                                {__('Width ', "3d-viewer")} <Device />
                            </PanelRow>
                        }
                        value={current(width)}
                        onChange={(value: string) =>
                            setAttributes({ styles: { ...styles, width: { ...width, [device]: value } } })
                        }
                        units={[
                            { value: 'px', label: 'px', default: 500 },
                            { value: '%', label: '%', default: 100 },
                        ]}
                    />
                </>
            )}
            <BUnitControl
                label={
                    <PanelRow className="gap5">
                        {__('Height ', "3d-viewer")} <Device />
                    </PanelRow>
                }
                value={current(height)}
                labelPosition="side"
                onChange={(value: string) =>
                    setAttributes({ styles: { ...styles, height: { ...height, [device]: value } } })
                }
                units={[
                    { value: 'px', label: 'px', default: 500 },
                    { value: '%', label: '%', default: 100 },
                    { value: 'vh', label: 'vh', default: 100 },
                ]}
            />
            <ColorControl
                value={bgColor || 'transparent'}
                defaultColor="transparent"
                label={__('Background Color', "3d-viewer")}
                onChange={(bgColor: string) => setAttributes({ styles: { ...styles, bgColor } })}
            />
        </PanelBody>
    );
};

export default compose(
    withSelect((select: any) => {
        // No core/editor store on the Widgets screen: sizes then edit the desktop value.
        return {
            device: select('core/editor')?.getDeviceType?.()?.toLowerCase() || 'desktop',
        };
    })
)(Style);
