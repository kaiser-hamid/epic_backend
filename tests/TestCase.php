<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Modules\Shared\Files\Models\StoredFile;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Uploads in tests never reach the real `files` disk.
        Storage::fake(StoredFile::DISK);
    }
}
