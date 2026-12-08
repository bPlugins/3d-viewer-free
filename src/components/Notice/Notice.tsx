import type { ReactNode } from 'react';

import './style.scss';

interface NoticeProps {
    className?: string;
    status?: 'info' | 'success' | 'warning' | 'danger';
    children: ReactNode;
}

const Notice = ({ className = 'mt10', status = 'info', children }: NoticeProps) => (
    <div className={`bPlNotice ${status} ${className}`}>
        <span>{children}</span>
    </div>
);

export default Notice;
