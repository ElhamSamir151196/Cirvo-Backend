<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Every feature test starts with the role / permission matrix in place. */
    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;
}
