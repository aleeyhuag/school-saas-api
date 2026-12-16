<?php

return [

    /*
    | Default hash driver.
    */
    'driver' => 'bcrypt',

    /*
    | Bcrypt cost. Laravel's default is 12; every extra step doubles the time a login spends
    | checking the password, and on a small shared server that is a noticeable slice of the
    | wait. 10 is still the widely accepted minimum for bcrypt and about 4x quicker than 12.
    | Existing passwords keep working: they are re-saved at this cost on the user's next login.
    | Set BCRYPT_ROUNDS=12 to go back.
    */
    'bcrypt' => [
        'rounds' => (int) env('BCRYPT_ROUNDS', 10),
        'verify' => env('HASH_VERIFY', true),
        'limit' => null,
    ],

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => env('HASH_VERIFY', true),
    ],

    'rehash_on_login' => true,

];
