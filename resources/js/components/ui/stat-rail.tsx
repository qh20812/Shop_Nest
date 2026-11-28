import * as React from 'react';

import { cx } from '@/lib/cx';

import styles from './stat-rail.module.css';

type StatRailTone = 'muted' | 'success' | 'danger';

export interface StatRailItem {
    key: string;
    label: string;
    value: React.ReactNode;
    /** Optional second line, e.g. a measured delta under the figure. */
    note?: React.ReactNode;
    noteTone?: StatRailTone;
    tooltip?: string;
}

interface StatRailProps {
    items: StatRailItem[];
    /** Accessible name for the definition list. */
    label?: string;
    /** Held to two columns on phones, the figures need a smaller size. */
    compactValues?: boolean;
    className?: string;
}

/**
 * Frosted register rail shared by the Admin and Seller dashboards.
 *
 * Layout supports four registers (Admin) and five (Seller). With five, the
 * first register leads on its own row on phones and widens on desktop.
 */
export default function StatRail({ items, label, compactValues = false, className }: StatRailProps) {
    return (
        <dl
            aria-label={label}
            data-count={items.length}
            data-compact={compactValues ? 'true' : undefined}
            className={cx(styles.rail, className)}
        >
            {items.map((item) => (
                <div key={item.key} title={item.tooltip} className={styles.item}>
                    <dt className={styles.label}>{item.label}</dt>
                    <dd className={styles.value}>{item.value}</dd>
                    {item.note !== undefined && item.note !== null && (
                        <dd data-tone={item.noteTone ?? 'muted'} className={styles.note}>
                            {item.note}
                        </dd>
                    )}
                </div>
            ))}
        </dl>
    );
}

export { StatRail };
