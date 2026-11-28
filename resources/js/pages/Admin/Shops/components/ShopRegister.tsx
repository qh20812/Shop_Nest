import React from 'react';

import styles from '../Shops.module.css';

interface ShopRegisterItem {
    key?: string;
    label: string;
    value: React.ReactNode;
}

interface ShopRegisterProps {
    items: ShopRegisterItem[];
    columns?: 2 | 3 | 4 | 5 | 6;
    ariaLabel?: string;
}

export default function ShopRegister({ items, columns, ariaLabel }: ShopRegisterProps) {
    const columnCount = columns ?? Math.min(Math.max(items.length, 2), 6);

    return (
        <dl className={styles.register} data-columns={columnCount} aria-label={ariaLabel}>
            {items.map((item, index) => (
                <div key={item.key ?? `${item.label}-${index}`} className={styles.registerItem}>
                    <dt className={styles.registerLabel}>{item.label}</dt>
                    <dd className={styles.registerValue}>{item.value}</dd>
                </div>
            ))}
        </dl>
    );
}
