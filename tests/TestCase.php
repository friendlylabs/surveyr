<?php

namespace Tests;

use App\Support\AssetStorage;
use App\Support\FileStorage;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every test starts with no saved settings read, uploads and form images kept on fake disks, never real storage
     * (the public asset check still fetches its public address: fake it with Http::fake), and no test email really sent.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Settings::forget();
        FileStorage::fake();
        AssetStorage::fake();
        MailSettings::fake();
    }
}
