import type { ReactNode } from 'react';
import { MediaUpload } from '@wordpress/block-editor';
import { Button, PanelRow, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import './style.scss';

interface InlineMediaUploadProps {
    className?: string;
    label?: ReactNode;
    value?: string;
    types?: string[];
    onChange: (url: string) => void;
    placeholder?: string;
}

// A URL field with a media library button beside it.
const InlineMediaUpload = ({ className, label = '', value, types = ['image'], onChange, placeholder = __('Enter URL', '3d-viewer') }: InlineMediaUploadProps) => (
    <div className={className}>
        {label && <label className="bPlLabel mb5">{label}</label>}

        <PanelRow className="bPlInlineMediaUpload">
            <TextControl value={value || ''} onChange={(val) => onChange(val)} placeholder={placeholder} />

            <MediaUpload
                allowedTypes={types}
                onSelect={(media) => onChange(media.url)}
                render={({ open }) => (
                    <Button className="button button-primary" onClick={open}>
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path d="M7.4,10h1.59v5c0,0.55,0.45,1,1,1h4c0.55,0,1-0.45,1-1v-5h1.59c0.89,0,1.34-1.08,0.71-1.71L12.7,3.7 c-0.39-0.39-1.02-0.39-1.41,0L6.7,8.29C6.07,8.92,6.51,10,7.4,10z M5,19c0,0.55,0.45,1,1,1h12c0.55,0,1-0.45,1-1s-0.45-1-1-1H6 C5.45,18,5,18.45,5,19z" />
                        </svg>
                    </Button>
                )}
            />
        </PanelRow>
    </div>
);

export default InlineMediaUpload;
