import { createInterpolateElement, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { HeroArt, SearchField, openInNewTab } from './shared';
import { Box, Cuboid, ExternalLink, Lightbulb, Puzzle } from './icons';
import type { ExtensionItem, ExtensionsData } from '../../utils/data';
import './screens.scss';
import './Extensions.scss';

/*
 * The Extensions tab: a list of bPlugins add-ons for 3D Viewer. Each is a separate plugin from
 * bplugins.com; this screen only describes them and links out.
 */

// Only http(s) or root-relative links from the catalogue reach an href or src.
const safeUrl = (url?: string) => {
    if (!url) return '';
    try {
        const parsed = new URL(url, window.location.origin);
        return /^https?:$/.test(parsed.protocol) ? parsed.href : '';
    } catch (_e) {
        return '';
    }
};

// Our add-ons' own marks, used when the catalogue sends no icon.
const EXT_MARKS: Record<string, JSX.Element> = {
    'wc-3d-model-viewer-pro': <><path d="M3.5 7.5 9 4.5l5.5 3v6L9 16.5l-5.5-3z" /><path d="M3.5 7.5 9 10.5l5.5-3" /><path d="M9 10.5v6" /><path d="M17 7h4" /><circle cx="18.5" cy="7" r="1.6" fill="currentColor" stroke="none" /><path d="M17 12h4" /><circle cx="20" cy="12" r="1.6" fill="currentColor" stroke="none" /><path d="M17 17h4" /><circle cx="18" cy="17" r="1.6" fill="currentColor" stroke="none" /></>,
    'cloud-storage-for-bplugins': <><path d="M7.3 18.4a4.8 4.8 0 0 1-.6-9.55 6.3 6.3 0 0 1 12.1-1.62 4.8 4.8 0 0 1-1.1 9.47" /><path d="M12 20.4v-8.8M12 11.6l-3 3M12 11.6l3 3" /></>,
};

const ExtMark = ({ id, size, weight }: { id: string; size: number; weight: number }) => (
    <svg width={size} height={size} viewBox='0 0 24 24' fill='none' stroke='currentColor' strokeWidth={(weight * 24) / size} strokeLinecap='round' strokeLinejoin='round' aria-hidden='true'>{EXT_MARKS[id]}</svg>
);

const Extensions = ({ extensions, pages }: any) => {
    const data = extensions as ExtensionsData;
    const items = data?.items || [];
    const [search, setSearch] = useState('');

    const list = useMemo(() => {
        const q = search.trim().toLowerCase();
        return q ? items.filter((e) => `${e.name} ${e.description}`.toLowerCase().includes(q)) : items;
    }, [items, search]);

    /* translators: %d: number of add-ons. */
    const countChip = sprintf(_n('%d Add-on', '%d Add-ons', items.length, '3d-viewer'), items.length);

    return <>
        <section className='bp3d-dash-hero bp3d-dash-hero--wide bp3d-dash-hero--extensions'>
            <div className='bp3d-dash-hero__copy'>
                <span className='bp3d-dash-hero__eyebrow bp3d-dash-title'>{__('Extensions', '3d-viewer')}</span>
                <div className='bp3d-dash-hero__lede'>
                    <h1>{__('Supercharge Your 3D Viewer', '3d-viewer')}</h1>
                    <div>
                        <p className='bp3d-dash-text'>
                            {__('Add-ons for 3D Viewer are separate plugins, available from bplugins.com.', '3d-viewer')}
                        </p>
                        <div className='bp3d-dash-chips'>
                            <span className='bp3d-dash-chip' style={{ minWidth: 128 }}><Cuboid size={14} weight={1.5} /> {countChip}</span>
                        </div>
                    </div>
                </div>
            </div>

            <HeroArt
                large
                blobs={[{ left: 477, top: -198.6 }, { left: 658.04, top: -66.11 }]}
                model={{ left: 541, top: 59.4 }}
                degree={{ left: 727.44, top: 72.04 }}
            />
        </section>

        <div className='bp3d-dash-ext bp3d-dash-ext--extensions'>
            <div className='bp3d-dash-subnav'>
                <div className='bp3d-dash-subnav__tabs'>
                    <span className='bp3d-dash-subnav__tab bp3d-dash-subnav__tab--on'><Puzzle size={13.17} weight={1.5} /> {__('Extensions', '3d-viewer')}</span>
                </div>
                <SearchField placeholder={__('Search extensions...', '3d-viewer')} label={__('Search extensions', '3d-viewer')} iconSize={13.17} weight={1.65} value={search} onChange={setSearch} />
            </div>

            <section className='bp3d-dash-shelf'>
                <div className='bp3d-dash-shelf__grid'>
                    {!list.length && <p className='bp3d-dash-text bp3d-dash-loading'>
                        {items.length ? __('No extensions match. Try a different keyword.', '3d-viewer') : __('No extensions are available yet.', '3d-viewer')}
                    </p>}
                    {list.map((ext) => <ExtensionCard key={ext.id} ext={ext} />)}
                </div>
            </section>

            <aside className='bp3d-dash-exthelp'>
                <div className='bp3d-dash-exthelp__info'>
                    <span className='bp3d-dash-exthelp__lamp'><Lightbulb size={14.81} weight={1.65} /></span>
                    <div>
                        <h3 className='bp3d-dash-title'>{__('Need help with extensions?', '3d-viewer')}</h3>
                        <p className='bp3d-dash-text'>
                            {createInterpolateElement(__('Check out our <a>documentation</a> or contact our support team for assistance.', '3d-viewer'), {
                                a: <a href={pages?.docs} {...openInNewTab} />,
                            })}
                        </p>
                    </div>
                </div>
                <a href={pages?.docs} {...openInNewTab} className='bp3d-dash-btn bp3d-dash-btn--ghost'>
                    <span className='bp3d-dash-title'>{__('View Docs', '3d-viewer')}</span> <ExternalLink size={14} weight={1.5} />
                </a>
            </aside>
        </div>
    </>;
};

const ExtensionCard = ({ ext }: { ext: ExtensionItem }) => {
    const icon = safeUrl(ext.icon);
    const learn = safeUrl(ext.url);

    return <article className='bp3d-dash-extcard'>
        <div className='bp3d-dash-extcard__shot'>
            {ext.includedInPro && <span className='bp3d-dash-extcard__pro'>{__('Pro', '3d-viewer').toUpperCase()}</span>}
            {icon ? <img src={icon} alt='' /> : EXT_MARKS[ext.id]
                ? <span className='bp3d-ext__glyph bp3d-ext__glyph--mark'><ExtMark id={ext.id} size={56} weight={1.25} /></span>
                : <span className='bp3d-ext__glyph'><Puzzle size={44} weight={1.25} /></span>}
        </div>

        <div className='bp3d-dash-extcard__body'>
            <div className='bp3d-dash-extcard__head'>
                <span className='bp3d-dash-extcard__icon'>{EXT_MARKS[ext.id] ? <ExtMark id={ext.id} size={20} weight={1.75} /> : <Box size={20} weight={1.75} />}</span>
                <div>
                    <h3 className='bp3d-dash-title'>{ext.name}</h3>
                </div>
            </div>
            {ext.description && <p className='bp3d-dash-text'>{ext.description}</p>}

            {learn && <div className='bp3d-dash-extcard__actions'>
                <a href={learn} {...openInNewTab} className='bp3d-dash-btn bp3d-dash-btn--ghost'>
                    <ExternalLink size={14} weight={1.75} /> {__('Learn More', '3d-viewer')}
                </a>
            </div>}
        </div>
    </article>;
};

export default Extensions;
