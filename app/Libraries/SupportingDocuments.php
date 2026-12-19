<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use InvalidArgumentException;
use Phar;
use PharData;
use RuntimeException;
use Throwable;

final class SupportingDocuments
{
    public const EXTENSIONS = ['pdf', 'docx', 'xlsx', 'jpg', 'jpeg', 'png', 'zip'];
    public const MAX_FILES = 5;
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 35 * 1024 * 1024;

    private const DIRECTORY = WRITEPATH . 'uploads/documents/';

    /** @return UploadedFile[] */
    public static function fromRequest(IncomingRequest $request): array
    {
        $files = $request->getFiles()['documents'] ?? [];

        return is_array($files) ? $files : [$files];
    }

    /** @param UploadedFile[] $files */
    public static function validate(array $files): ?string
    {
        $count = 0;
        $total = 0;
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                return 'Choose a valid supporting document.';
            }
            if ($file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (++$count > self::MAX_FILES) {
                return 'Choose up to 5 supporting documents.';
            }
            if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return 'A supporting document exceeds the upload size limit.';
            }
            if (!$file->isValid()) {
                return 'A supporting document did not upload completely. Please select the files again.';
            }
            $size = $file->getSize();
            if ($size < 1 || $size > self::MAX_BYTES) {
                return 'Each supporting document must be nonempty and no larger than 10 MB.';
            }
            $total += $size;
            if ($total > self::MAX_TOTAL_BYTES) {
                return 'Choose supporting documents totaling 35 MB or less.';
            }

            $extension = strtolower($file->getClientExtension());
            if (!in_array($extension, self::EXTENSIONS, true) || !self::matchesType($file, $extension)) {
                return 'Choose valid PDF, DOCX, XLSX, JPEG, PNG, or ZIP files with matching extensions.';
            }
        }

        return null;
    }

    private static function matchesType(UploadedFile $file, string $extension): bool
    {
        $path = $file->getTempName();

        return match ($extension) {
            'jpg', 'jpeg' => (@getimagesize($path)[2] ?? null) === IMAGETYPE_JPEG,
            'png' => (@getimagesize($path)[2] ?? null) === IMAGETYPE_PNG,
            'pdf' => file_get_contents($path, false, null, 0, 5) === '%PDF-'
                && str_contains(file_get_contents($path, false, null, -min(1024, $file->getSize())), '%%EOF'),
            'zip', 'docx', 'xlsx' => self::matchesArchive($path, $extension),
            default => false,
        };
    }

    private static function matchesArchive(string $path, string $extension): bool
    {
        if (file_get_contents($path, false, null, 0, 4) !== "PK\x03\x04") {
            return false;
        }

        // Inspect the ZIP directory without extracting entries. PharData needs a filename extension.
        $copy = null;
        try {
            if (pathinfo($path, PATHINFO_EXTENSION) === '') {
                $copy = WRITEPATH . 'cache/' . bin2hex(random_bytes(16)) . '.zip';
                if (!copy($path, $copy)) {
                    return false;
                }
            }
            $archive = new PharData($copy ?? $path);
            if (!$archive->isFileFormat(Phar::ZIP)) {
                return false;
            }
            if ($extension === 'zip') {
                return true;
            }

            $part = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
            return isset($archive['[Content_Types].xml'], $archive[$part])
                && !isset($archive[dirname($part) . '/vbaProject.bin']);
        } catch (Throwable) {
            return false;
        } finally {
            unset($archive);
            if ($copy !== null && is_file($copy)) {
                @unlink($copy);
            }
        }
    }

    /**
     * @param UploadedFile[] $files Validated uploads
     * @return list<array{stored_name: string, original_name: string, size_bytes: int}>
     */
    public static function store(array $files): array
    {
        $stored = [];
        try {
            foreach ($files as $file) {
                if ($file->getError() === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $name = pathinfo($file->getClientName(), PATHINFO_FILENAME);
                $name = trim(preg_replace('/[^\pL\pM\pN.() _-]+/u', '_', $name) ?? '', '. ');
                $name = mb_strcut($name !== '' ? $name : 'document', 0, 200, 'UTF-8');
                $metadata = [
                    'stored_name' => bin2hex(random_bytes(16)),
                    'original_name' => $name . '.' . strtolower($file->getClientExtension()),
                    'size_bytes' => $file->getSize(),
                ];
                if (!$file->move(self::DIRECTORY, $metadata['stored_name'])) {
                    throw new RuntimeException('Unable to move a supporting document.');
                }
                $stored[] = $metadata;
            }
        } catch (Throwable $exception) {
            foreach ($stored as $document) {
                self::remove($document['stored_name']);
            }
            throw new RuntimeException('Unable to store the supporting documents.', 0, $exception);
        }

        return $stored;
    }

    public static function path(string $storedName): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $storedName)) {
            throw new InvalidArgumentException('Invalid supporting document storage name.');
        }

        return self::DIRECTORY . $storedName;
    }

    public static function remove(string $storedName): void
    {
        $path = self::path($storedName);
        if (is_file($path) && !@unlink($path)) {
            log_message('error', 'Unable to remove a stored supporting document.');
        }
    }
}
