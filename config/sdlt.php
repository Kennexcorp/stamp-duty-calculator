<?php

/*
|--------------------------------------------------------------------------
| Stamp Duty Land Tax (SDLT) Configuration
|--------------------------------------------------------------------------
|
| Rate bands and thresholds for residential property purchases in England.
| Effective from 1 April 2025 (temporary reliefs reverted).
|
| When HMRC changes rates, edit this file only — no code changes required.
|
| All monetary values are in whole pounds. Rates are whole percentages.
|
| Band structure: each band's `limit` is its upper boundary (inclusive).
| The lower boundary of each band is the previous band's limit (or 0 for
| the first band). The final band has a null limit, meaning no upper cap.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Standard Residential Rates
    |--------------------------------------------------------------------------
    */
    'standard' => [
        'bands' => [
            ['limit' => 125000,  'rate' => 0],
            ['limit' => 250000,  'rate' => 2],
            ['limit' => 925000,  'rate' => 5],
            ['limit' => 1500000, 'rate' => 10],
            ['limit' => null,    'rate' => 12],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | First-Time Buyer Relief
    |--------------------------------------------------------------------------
    |
    | Applies only when the purchase price is at or below the price_cap.
    | Above the cap, standard rates apply with no relief whatsoever.
    |
    */
    'first_time_buyer' => [
        'price_cap' => 500000,
        'bands' => [
            ['limit' => 300000, 'rate' => 0],
            ['limit' => 500000, 'rate' => 5],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Additional Property Surcharge
    |--------------------------------------------------------------------------
    |
    | A flat surcharge added on top of each standard rate band.
    | Effective from 31 October 2024 (increased from 3% to 5%).
    |
    */
    'additional_property' => [
        'surcharge_rate' => 5,
    ],

];
