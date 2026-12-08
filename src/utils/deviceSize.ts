const SIZE = /^\d*\.?\d+(px|%|vh|vw|em|rem)?$/i;

/**
 * Versions before 2.1.3 could spread a pre-1.8.9 string size ("350px") into the per-device object, leaving
 * {0:'3',1:'5',2:'0',3:'p',4:'x',tablet:'250px'} with no desktop value. Rebuild that string as the desktop
 * size when desktop is missing; a size the block already has is never changed.
 */
export const repairSize = <T,>(value: T): T => {
    if (!value || typeof value !== 'object' || Array.isArray(value) || !('0' in value)) return value;

    const saved = value as Record<string, unknown>;
    const devices = Object.fromEntries(Object.entries(saved).filter(([key]) => !/^\d+$/.test(key)));

    let old = '';
    for (let i = 0; typeof saved[i] === 'string' && (saved[i] as string).length === 1; i++) old += saved[i];
    if (!devices.desktop && SIZE.test(old)) devices.desktop = old;

    return devices as T;
};
