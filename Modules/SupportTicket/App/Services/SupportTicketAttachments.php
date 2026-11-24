<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SupportTicketAttachments
{
    public const MAX_FILES = 5;

    public const MAX_KIB = 5120;

    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function __construct(private readonly SupportTicketAttachmentScanner $scanner) {}

    public function verifyUploads(array $data): void
    {
        if (($data['image'] ?? null) instanceof UploadedFile) {
            $this->scanner->verify($data['image'], 'image');
        }

        foreach ($data['attachments'] ?? [] as $index => $attachment) {
            $this->scanner->verify($attachment, "attachments.{$index}");
        }
    }

    /** @param list<array{disk:string,path:string}> $written */
    public function store(UploadedFile $file, int $tenantId, int $ticketId, array &$written): array
    {
        $disk = config('supportticket.attachment_disk', 's3');
        $directory = "private-support/{$tenantId}/{$ticketId}";
        $name = (string) Str::uuid();
        $path = "{$directory}/{$name}";
        $written[] = ['disk' => $disk, 'path' => $path];

        if (Storage::disk($disk)->putFileAs($directory, $file, $name, ['visibility' => 'private']) === false) {
            throw new RuntimeException('Could not store the support attachment.');
        }

        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $originalName = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName));

        return [
            'disk' => $disk,
            'path' => $path,
            'file_name' => mb_substr($originalName ?: 'attachment', 0, 200),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ];
    }

    public function download(string $disk, string $path, string $name): StreamedResponse
    {
        $filesystem = Storage::disk($disk);
        abort_unless($filesystem->exists($path), 404);

        return $filesystem->download($path, $name, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param list<array{disk:string,path:string}> $written */
    public function cleanUp(array $written): void
    {
        foreach ($written as $file) {
            try {
                Storage::disk($file['disk'])->delete($file['path']);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }
}
