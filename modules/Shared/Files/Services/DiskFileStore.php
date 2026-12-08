<?php

namespace Modules\Shared\Files\Services;

use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Models\StoredFile;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Writes to the `files` disk. Its driver (local folder or an S3-compatible server), root and public URL come from
 * `config/filesystems.php`.
 */
final class DiskFileStore implements FileStore
{
    /** Length of the random part of a file name. */
    private const int HASH_LENGTH = 8;

    public function __construct(
        private readonly FilesystemFactory $filesystems,
        private readonly LoggerInterface $logger,
    ) {}

    public function put(UploadedFile $upload, string $directory, User $uploadedBy): StoredFile
    {
        $path = $this->filesystems->disk(StoredFile::DISK)->putFileAs($directory, $upload, $this->fileName($upload));

        if ($path === false) {
            throw new RuntimeException("The upload could not be written to {$directory}.");
        }

        return new StoredFile([
            'path' => $path,
            // Read from the content, not the name or the browser's claim.
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size' => (int) $upload->getSize(),
            'uploaded_by' => $uploadedBy->id,
        ]);
    }

    /** `{time}-{hash}.{ext}`, e.g. `143005-k3f9a2c1.jpg`; the extension comes from the content. */
    private function fileName(UploadedFile $upload): string
    {
        $extension = $upload->guessExtension() ?? 'bin';

        return now()->format('His').'-'.Str::lower(Str::random(self::HASH_LENGTH)).'.'.$extension;
    }

    public function discard(StoredFile $file): void
    {
        try {
            $this->filesystems->disk(StoredFile::DISK)->delete($file->path);
        } catch (Throwable $exception) {
            $this->logger->warning('Unsaved upload left on the files disk.', [
                'path' => $file->path,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function read(StoredFile $file): ?string
    {
        $content = $this->filesystems->disk(StoredFile::DISK)->get($file->path);

        if ($content === null) {
            $this->logger->warning('Recorded file missing from the files disk.', ['path' => $file->path]);
        }

        return $content;
    }
}
