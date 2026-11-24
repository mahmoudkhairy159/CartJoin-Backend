<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class SupportTicketAttachmentScanner
{
    public function verify(UploadedFile $file, string $field): void
    {
        $endpoint = config('supportticket.attachment_scan_endpoint');
        abort_unless(is_string($endpoint) && preg_match('/^(unix|tcp):\/\/./', $endpoint), 503,
            __('supportticket::attachments.scan-unavailable'));

        $connection = @stream_socket_client($endpoint, timeout: 3);
        abort_unless(is_resource($connection), 503, __('supportticket::attachments.scan-unavailable'));

        try {
            stream_set_timeout($connection, 5);
            $result = $this->scan($connection, $file);
        } finally {
            fclose($connection);
        }

        if (str_starts_with($result, 'stream: ') && str_ends_with($result, ' FOUND')) {
            throw ValidationException::withMessages([$field => __('supportticket::attachments.scan-rejected')]);
        }

        abort_unless($result === 'stream: OK', 503, __('supportticket::attachments.scan-unavailable'));
    }

    /** @param resource $connection */
    private function scan($connection, UploadedFile $file): string
    {
        $input = @fopen($file->getPathname(), 'rb');
        abort_unless(is_resource($input), 503, __('supportticket::attachments.scan-unavailable'));

        try {
            $this->write($connection, "zINSTREAM\0");

            while (! feof($input)) {
                $chunk = fread($input, 65536);
                abort_if($chunk === false, 503, __('supportticket::attachments.scan-unavailable'));

                if ($chunk !== '') {
                    $this->write($connection, pack('N', strlen($chunk)).$chunk);
                }
            }

            $this->write($connection, pack('N', 0));
        } finally {
            fclose($input);
        }

        $response = stream_get_line($connection, 2048, "\0");

        return is_string($response) ? trim($response) : '';
    }

    /** @param resource $connection */
    private function write($connection, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($connection, $data);
            abort_if($written === false || $written === 0, 503, __('supportticket::attachments.scan-unavailable'));
            $data = substr($data, $written);
        }
    }
}
