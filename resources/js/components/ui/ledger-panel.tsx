import * as React from 'react';

import { cx } from '@/lib/cx';
import { renderIcon, type IconProp } from '@/lib/icon';

import styles from './ledger-panel.module.css';

export interface LedgerPanelItem {
    key: React.Key;
    primary: React.ReactNode;
    secondary?: React.ReactNode;
}

interface LedgerPanelProps {
    /** Heading id, used as the section's accessible name. */
    id: string;
    title: string;
    icon?: IconProp;
    /** Small count beside the heading, e.g. a total the list is capped at. */
    meta?: React.ReactNode;
    items: LedgerPanelItem[];
    empty: string;
    className?: string;
}

/**
 * Hairline ledger shared by the Admin and Seller dashboards: a head with an
 * icon, a title and a count, then ruled rows.
 */
export default function LedgerPanel({ id, title, icon, meta, items, empty, className }: LedgerPanelProps) {
    return (
        <section aria-labelledby={id} className={cx(styles.panel, className)}>
            <div className={styles.head}>
                <h2 id={id} className={styles.title}>
                    {icon && <span className={styles.icon}>{renderIcon(icon)}</span>}
                    {title}
                </h2>
                {meta !== undefined && meta !== null && <span className={styles.meta}>{meta}</span>}
            </div>

            {items.length > 0 ? (
                <ul className={styles.list}>
                    {items.map((item) => (
                        <li key={item.key} className={styles.row}>
                            <span className={styles.primary}>{item.primary}</span>
                            {item.secondary !== undefined && item.secondary !== null && (
                                <span className={styles.secondary}>{item.secondary}</span>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className={styles.empty}>{empty}</p>
            )}
        </section>
    );
}

export { LedgerPanel };
