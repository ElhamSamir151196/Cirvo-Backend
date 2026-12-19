<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform super admin
    |--------------------------------------------------------------------------
    |
    | Read by SuperAdminSeeder (php artisan db:seed). When phone and password are
    | both set, the seeder creates this account, or promotes it if the phone
    | already exists. Leave them empty to skip; the cirvo:super-admin command
    | still works either way.
    |
    */

    'super_admin' => [
        'phone' => env('ADMIN_PHONE_NUMBER'),
        'password' => env('ADMIN_PASSWORD'),
        'name' => env('ADMIN_NAME', 'Platform Admin'),
    ],

];
