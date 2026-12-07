<?php

namespace Modules\Shared\Files\Services;

use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\UploadedFile;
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
    public function __construct(
        private readonly FilesystemFactory $filesystems,
        private readonly LoggerInterface $logger,
    ) {}

    public function put(UploadedFile $upload, string $directory, User $uploadedBy): StoredFile
    {
        $path = $this->filesystems->disk(StoredFile::DISK)->putFile($directory, $upload);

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
}
