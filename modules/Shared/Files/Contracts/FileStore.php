<?php

namespace Modules\Shared\Files\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Files\Models\StoredFile;

/**
 * Keeps uploaded files for any module on the `files` disk, recorded in `sh_files`. The record that owns a file
 * references its `StoredFile` by id.
 *
 * A disk is not transactional, so a file is written first and recorded with its owner:
 *
 * 1. `put()` the upload once the owner has passed its checks.
 * 2. Save the returned record in the transaction that saves the owner, and reference its id there.
 * 3. If that transaction fails, `discard()` the file.
 */
interface FileStore
{
    /**
     * Writes the upload under `$directory` (e.g. `prescription/2026/12/31/dhk2612310042`) as `{time}-{hash}.{ext}`
     * (`143005-k3f9a2c1.jpg`: the time it was written, a random part, and the extension of its actual content, never
     * of its name), and returns its record, not yet saved.
     */
    public function put(UploadedFile $upload, string $directory, User $uploadedBy): StoredFile;

    /**
     * Deletes a `put()` file whose record was never saved. Never throws: a file it cannot delete is left behind and
     * logged.
     */
    public function discard(StoredFile $file): void;

    /**
     * The file's content; null when it is missing from the disk.
     */
    public function read(StoredFile $file): ?string;
}
