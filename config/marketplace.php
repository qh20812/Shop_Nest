<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Platform commission
    |--------------------------------------------------------------------------
    |
    | Fallback commission percentage used when a seller has no shop or the
    | shop row has no commission_rate. Orders snapshot the effective rate in
    | order_items.commission_rate so later changes never rewrite history.
    |
    */
    'default_commission_rate' => (float) env('MARKETPLACE_COMMISSION_RATE', 10),
];
