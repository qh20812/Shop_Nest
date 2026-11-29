import { getOwnerName, getShopImageUrl, getShopInitial, getShopName, type ShopLike } from '../shop-utils';
import styles from '../Shops.module.css';

interface ShopIdentityProps {
    shop: ShopLike;
    showOwner?: boolean;
    showEmail?: boolean;
    showId?: boolean;
}

export default function ShopIdentity({ shop, showOwner = true, showEmail = true, showId = false }: ShopIdentityProps) {
    const name = getShopName(shop);
    const owner = getOwnerName(shop);
    const image = getShopImageUrl(shop);

    return (
        <div className={styles.shop}>
            {image ? (
                <img src={image} alt={name} className={styles.shopImage} />
            ) : (
                <span className={styles.shopInitial} aria-hidden="true">
                    {getShopInitial(shop)}
                </span>
            )}

            <div className={styles.shopBody}>
                <span className={styles.shopName} title={name}>
                    {name}
                </span>
                {showOwner && (
                    <span className={styles.shopOwner} title={owner}>
                        {owner}
                    </span>
                )}
                {showEmail && shop.email && (
                    <span className={styles.shopEmail} title={shop.email}>
                        {shop.email}
                    </span>
                )}
                {showId && <span className={styles.shopMeta}>#{shop.id}</span>}
            </div>
        </div>
    );
}
