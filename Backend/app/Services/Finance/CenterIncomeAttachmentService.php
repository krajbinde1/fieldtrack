<?php

namespace App\Services\Finance;

use App\Models\CenterIncome;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CenterIncomeAttachmentService
{
    public const DISK = 'local';

    public const MAX_KILOBYTES = 10240;

    public const MAX_COUNT = 10;

    /** @var list<string> */
    public const MIMES = [
        'image/jpeg',
        'image/png',
        'application/pdf',
    ];

    /** @var list<string> */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public function __construct(private readonly OrganizationAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public static function fileRules(string $field = 'documents'): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.self::MAX_COUNT],
            $field.'.*' => [
                'file',
                'max:'.self::MAX_KILOBYTES,
                'mimes:'.implode(',', self::EXTENSIONS),
                'mimetypes:'.implode(',', self::MIMES),
            ],
        ];
    }

    /**
     * @param  list<UploadedFile>|array<int, mixed>  $files
     * @return list<array{id: string, disk: string, path: string, original_name: string, mime: string, size: int}>
     */
    public function storeMany(CenterIncome $income, array $files): array
    {
        $uploads = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $uploads[] = $file;
            }
        }

        if ($uploads === []) {
            return [];
        }

        if (count($uploads) > self::MAX_COUNT) {
            throw ValidationException::withMessages([
                'documents' => 'Attach at most '.self::MAX_COUNT.' supporting documents.',
            ]);
        }

        $stored = [];
        try {
            foreach ($uploads as $file) {
                $stored[] = $this->storeOne($income, $file);
            }
        } catch (\Throwable $exception) {
            foreach ($stored as $document) {
                Storage::disk($document['disk'])->delete($document['path']);
            }
            throw $exception;
        }

        return $stored;
    }

    /**
     * @return array{id: string, disk: string, path: string, original_name: string, mime: string, size: int}
     */
    public function storeOne(CenterIncome $income, UploadedFile $file): array
    {
        $this->assertAllowed($file);

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        if (! in_array($extension, self::EXTENSIONS, true)) {
            $extension = $file->guessExtension() ?: 'bin';
        }

        $id = (string) Str::uuid();
        $path = $file->storeAs(
            'center-incomes/'.$income->center_id.'/'.$income->id,
            $id.'.'.$extension,
            self::DISK,
        );

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'documents' => 'The supporting document could not be stored.',
            ]);
        }

        return [
            'id' => $id,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $this->safeName($file->getClientOriginalName()),
            'mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
            'size' => (int) $file->getSize(),
        ];
    }

    public function assertAllowed(UploadedFile $file): void
    {
        $mime = (string) $file->getMimeType();
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $maxBytes = self::MAX_KILOBYTES * 1024;

        if (
            ! in_array($mime, self::MIMES, true)
            || ! in_array($extension, self::EXTENSIONS, true)
            || $file->getSize() > $maxBytes
        ) {
            throw ValidationException::withMessages([
                'documents' => 'Supporting documents must be PDF, JPG, JPEG, or PNG files no larger than 10 MB.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function documentFor(CenterIncome $income, string $documentId): array
    {
        $document = $income->findDocument($documentId);
        abort_unless(is_array($document), 404);
        abort_unless(
            isset($document['disk'], $document['path'])
            && Storage::disk((string) $document['disk'])->exists((string) $document['path']),
            404,
            'Supporting document is missing.',
        );

        return $document;
    }

    public function stream(CenterIncome $income, string $documentId, bool $download = false): StreamedResponse
    {
        $document = $this->documentFor($income, $documentId);
        $filename = $this->safeName((string) ($document['original_name'] ?? 'document'));
        $headers = [
            'Content-Type' => (string) ($document['mime'] ?? 'application/octet-stream'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($download) {
            return Storage::disk((string) $document['disk'])->download(
                (string) $document['path'],
                $filename,
                $headers,
            );
        }

        $headers['X-Frame-Options'] = 'SAMEORIGIN';
        $headers['Content-Security-Policy'] = "frame-ancestors 'self'";

        return Storage::disk((string) $document['disk'])->response(
            (string) $document['path'],
            $filename,
            $headers,
            'inline',
        );
    }

    public function assertCanAccessIncome(User $user, CenterIncome $income, int $centerId): void
    {
        abort_unless((int) $income->center_id === $centerId, 404);
        abort_unless($this->access->centerQuery($user)->whereKey($centerId)->exists(), 403);
    }

    public function safeName(string $name): string
    {
        $clean = str_replace(['\\', '/'], '-', trim($name));

        return $clean !== '' ? $clean : 'document';
    }
}
