<?php

return [

    /*
     * IndexNow key (indexnow.org): 8 to 128 letters, digits and dashes. The
     * site answers at /<key>.txt with the key itself, and indexnow:submit
     * (hourly) reports the changed addresses. Empty: off.
     */
    'indexnow_key' => env('INDEXNOW_KEY'),
];
