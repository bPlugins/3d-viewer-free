//@ts-nocheck
import { useMemo } from "react";
import { safeStyleAttributes } from "../../../../utils/safeStyles";

// Per-device size as a CSS string; a missing device falls back to desktop, never to the whole object.
const size = (value: any, device: string): string => {
    if (value && typeof value === 'object') return value[device] || value.desktop || '';
    return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
};

const Style = ({ attributes }: { attributes: any }) => {
    const { woo, progressBar } = attributes;

    // Computed during render, not in an effect: the first paint already has the viewer's height (no layout shift).
    const CSS = useMemo(() => {
        const { styles = {}, uniqueId } = safeStyleAttributes({ styles: attributes.styles, uniqueId: attributes.uniqueId });
        const { progressBarColor = '#666' } = styles;
        return `
        #${uniqueId} {
            width: 100%;
        }
        .pop-up-content-wrap #${uniqueId} {
            height: ${size(styles.height, 'desktop')};
        }
        #${uniqueId} .select {display: none}
        
        #${uniqueId} model-viewer {
            background-color: ${styles?.bgColor};
            ${styles?.bgImage ? `background:url(${JSON.stringify(styles.bgImage)}) no-repeat center center;background-size: cover;` : " "} 
        }
        #${uniqueId} model-viewer::part(default-progress-bar) {
             display: ${!progressBar ? "none" : "block"}
        }
        #${uniqueId} .b3dviewer-wrapper {
            width: ${woo ? "100%" : `${size(styles.width, 'desktop')}`};
            height: ${woo ? '100%' : size(styles.height, 'desktop')};
        }
        #${uniqueId} .online_3d_viewer {
            height: ${woo ? '100%' : size(styles.height, 'desktop')};
            width: 100%;
        }
        @media screen and (max-width: 1024px){
            #${uniqueId} .online_3d_viewer,
            #${uniqueId} .b3dviewer-wrapper {
                width: ${woo ? "100%" : `${size(styles.width, 'tablet')}`};
                height: ${woo ? '100%' : size(styles.height, 'tablet')};
            }
        }
        @media screen and (max-width: 640px){
            #${uniqueId} .online_3d_viewer,
            #${uniqueId} .b3dviewer-wrapper {
                width: ${woo ? "100%" : `${size(styles.width, 'mobile')}`};
                height: ${size(styles.height, 'mobile')};
            }
        }
        #${uniqueId} model-viewer::part(default-progress-bar){
            background: ${progressBarColor};
        }
    `.replaceAll(/\n?\s\s/g, "");
    }, [attributes.uniqueId, attributes.styles, progressBar, woo]);

    return <style>{CSS}</style>;
};

export default Style;
