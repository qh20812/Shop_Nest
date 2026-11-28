import type { Shop } from './types';

export type ShopLike = Pick<Shop, 'id'> & {
    name?: string | null;
    username?: string | null;
    first_name?: string | null;
    last_name?: string | null;
    email?: string | null;
    shop_logo?: string | null;
    avatar?: string | null;
    avatar_url?: string | null;
};

export const getShopName = (shop: ShopLike): string => shop.name?.trim() || shop.username?.trim() || `#${shop.id}`;

export const getOwnerName = (shop: ShopLike): string => {
    const fullName = `${shop.first_name ?? ''} ${shop.last_name ?? ''}`.trim();

    return fullName || shop.username?.trim() || `#${shop.id}`;
};

export const getShopImageUrl = (shop: ShopLike): string | null => {
    const value = shop.shop_logo || shop.avatar_url || shop.avatar;

    if (!value) {
        return null;
    }

    if (/^https?:\/\//i.test(value) || value.startsWith('/')) {
        return value;
    }

    return `/storage/${value.replace(/^\/?storage\//, '')}`;
};

export const getShopInitial = (shop: ShopLike): string => {
    const name = getShopName(shop).replace(/^#/, '').trim();

    return name.charAt(0).toUpperCase() || '?';
};
