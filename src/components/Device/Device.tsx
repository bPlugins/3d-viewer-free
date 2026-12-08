import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

import './style.scss';

const devices = [
    { type: 'Desktop', name: 'desktop', icon: 'dashicons-desktop' },
    { type: 'Tablet', name: 'tablet', icon: 'dashicons-tablet' },
    { type: 'Mobile', name: 'mobile', icon: 'dashicons-smartphone' },
];

// Desktop / Tablet / Mobile buttons that switch the editor's preview device.
const Device = ({ className = '' }: { className?: string }) => {
    const device: string = useSelect((select) => {
        const editor = select('core/editor') as any;
        const editPost = select('core/edit-post') as any;
        const getDeviceType = editor?.getDeviceType || editPost?.getDeviceType || editPost?.__experimentalGetPreviewDeviceType;

        return (getDeviceType ? getDeviceType() : 'desktop')?.toLowerCase() || 'desktop';
    }, []);

    const editor = useDispatch('core/editor') as any;
    const editPost = useDispatch('core/edit-post') as any;
    const setDevice = editor?.setDeviceType || editPost?.setDeviceType || editPost?.__experimentalSetPreviewDeviceType;

    const labels: Record<string, string> = {
        desktop: __('Desktop', '3d-viewer'),
        tablet: __('Tablet', '3d-viewer'),
        mobile: __('Mobile', '3d-viewer'),
    };
    const active = devices.some(({ name }) => name === device) ? device : 'desktop';

    return (
        <div className={`bPlDeviceControl ${className}`} style={{ display: 'flex' }} onMouseDown={(e) => e.stopPropagation()} onClick={(e) => e.stopPropagation()}>
            {devices.map(({ type, name, icon }) => {
                const isActive = name === active;

                return (
                    <button
                        key={name}
                        type="button"
                        className={isActive ? 'active' : ''}
                        aria-label={labels[name]}
                        aria-pressed={isActive}
                        title={labels[name]}
                        onMouseDown={(e) => e.stopPropagation()}
                        onClick={(e) => {
                            e.preventDefault();
                            e.stopPropagation();
                            if (setDevice) setDevice(type);
                        }}
                    >
                        <span className={`dashicons ${icon} ${isActive ? 'active' : ''}`} />
                    </button>
                );
            })}
        </div>
    );
};

export default Device;
