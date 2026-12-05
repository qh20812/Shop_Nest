<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Storefront contact details
    |--------------------------------------------------------------------------
    |
    | Admin > Settings > System writes these into the settings table; the
    | values below are the fallback for a fresh install and tests.
    |
    */
    'email' => env('SHOPNEST_SUPPORT_EMAIL', 'support@shopnest.id.vn'),
    'phone' => env('SHOPNEST_SUPPORT_PHONE', '1900 6886'),
    'address' => env('SHOPNEST_SUPPORT_ADDRESS', 'Tầng 5 Tòa nhà Emporium, 184 Lê Đại Hành, Phường 15, Quận 11, TP. Hồ Chí Minh'),
];
