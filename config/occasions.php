<?php

/*
|--------------------------------------------------------------------------
| Moving important days
|--------------------------------------------------------------------------
|
| Fixed days (Yılbaşı, Sevgililer Günü …) repeat on the same date and
| Mother's / Father's Day follow their weekday rule (Occasion::advance()).
| The two Bayrams follow the Diyanet calendar, so their dates are listed
| here by year (the first day, Y-m-d). When a year is missing the date is
| left as it is and the panel's Önemli Günler list marks it "Tarih girilmeli".
|
*/

return [
    'diyanet' => [
        'ramadan_bayram' => [
            2027 => '2027-03-10',
        ],
        'kurban_bayram' => [
            2027 => '2027-05-16',
        ],
    ],
];
