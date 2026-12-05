<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third-party carriers
    |--------------------------------------------------------------------------
    |
    | Manual handover: the seller (or an admin) records the carrier and the
    | tracking number. Tracking URLs stay empty until the exact carrier URL is
    | configured; the UI then shows the tracking number without a link.
    |
    */
    'providers' => [
        'jnt' => [
            'label' => 'J&T Express',
            'enabled' => true,
            'tracking_url' => env('SHIPPING_JNT_TRACKING_URL'),
        ],
        'ghn' => [
            'label' => 'GHN',
            'enabled' => true,
            'tracking_url' => env('SHIPPING_GHN_TRACKING_URL'),
        ],
        'viettel_post' => [
            'label' => 'Viettel Post',
            'enabled' => true,
            'tracking_url' => env('SHIPPING_VIETTEL_POST_TRACKING_URL'),
        ],
        'vnpost' => [
            'label' => 'VNPost',
            'enabled' => true,
            'tracking_url' => env('SHIPPING_VNPOST_TRACKING_URL'),
        ],
        'other' => [
            'label' => 'Khác',
            'enabled' => true,
            'tracking_url' => null,
            'requires_name' => true,
        ],
    ],
];
