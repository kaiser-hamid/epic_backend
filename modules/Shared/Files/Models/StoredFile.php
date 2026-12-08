<?php

namespace Modules\Shared\Files\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Modules\Shared\Auth\Models\User;

/**
 * A file the ERP keeps (e.g. a photo of a bill's prescription), recorded by its path relative to the `files` disk. A
 * record that owns a file references it by id (`sh_billing_documents.file_id`); the file itself knows nothing of
 * its owner.
 *
 * Only the relative path is stored, so the whole directory can move to another server or disk: copy it and change
 * the `files` disk's config (`config/filesystems.php`), and every `url()` follows.
 */
#[Table('sh_files')]
#[Fillable(['path', 'mime_type', 'size', 'uploaded_by'])]
final class StoredFile extends Model
{
    /** The disk in `config/filesystems.php` that holds every file. */
    public const string DISK = 'files';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /** The file's public URL: the `files` disk's base URL (config) plus the stored path. */
    public function url(): string
    {
        return Storage::disk(self::DISK)->url($this->path);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
