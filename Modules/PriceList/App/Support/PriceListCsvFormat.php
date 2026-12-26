<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Support;

use Illuminate\Support\Collection;
use Modules\PriceList\App\Contracts\PriceListCsvRepositoryInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use RuntimeException;

final readonly class PriceListCsvFormat
{
    public const MAX_FILE_KIB = 2048;

    public const MAX_ROWS = 5000;

    private const MAX_ERRORS = 100;

    private const HEADER = ['sku', 'min_quantity', 'price'];

    private const UNSAFE_SKU_PREFIX = '/\A(?:[ \t\r\n]*[=+\-@\'＝＋－＠]|[\t\r\n])/u';

    public function __construct(
        private PriceListCsvRepositoryInterface $repository,
        private CommercePolicyInterface $commercePolicy,
    ) {}

    /**
     * @return array{row_count: int, error_count: int, errors: list<array{row: int, code: string}>, validated_rows: list<array{variant_id: int, min_quantity: int, price: ?string}>}
     */
    public function validate(string $contents, int $tenantId, bool $allowsPercentage): array
    {
        $records = [];
        $errors = [];
        $rowCount = 0;
        $recordError = static function (int $row, string $code) use (&$errors): void {
            $errors[] = ['row' => $row, 'code' => $code];
        };

        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the CSV parser stream.');
        }

        try {
            if (str_starts_with($contents, "\xef\xbb\xbf")) {
                $contents = substr($contents, 3);
            }
            fwrite($stream, $contents);
            rewind($stream);
            $header = fgetcsv($stream, null, ',', '"', '');
            if ($header !== self::HEADER) {
                $recordError(1, 'header');
            } else {
                $line = 1;
                while (($fields = fgetcsv($stream, null, ',', '"', '')) !== false) {
                    $line++;
                    if ($fields === [null]) {
                        continue;
                    }

                    $rowCount++;
                    if ($rowCount > self::MAX_ROWS) {
                        $recordError($line, 'row-limit');
                        break;
                    }

                    $parsed = $this->parse($fields);
                    if (is_string($parsed)) {
                        $recordError($line, $parsed);
                    } else {
                        $records[$line] = $parsed;
                    }
                }
                if ($rowCount === 0) {
                    $recordError(2, 'empty');
                }
            }
        } finally {
            fclose($stream);
        }

        $items = $this->resolve($records, $tenantId, $allowsPercentage, $recordError);
        usort($errors, static fn (array $first, array $second): int => $first['row'] <=> $second['row']);

        return [
            'row_count' => $rowCount,
            'error_count' => count($errors),
            'errors' => array_slice($errors, 0, self::MAX_ERRORS),
            'validated_rows' => $errors === [] ? $items : [],
        ];
    }

    /** @return array{sku: string, min_quantity: int, price: ?string}|string */
    private function parse(array $fields): array|string
    {
        if (count($fields) !== count(self::HEADER)) {
            return 'columns';
        }

        $sku = (string) $fields[0];
        if (str_starts_with($sku, "'") && preg_match(self::UNSAFE_SKU_PREFIX, substr($sku, 1))) {
            $sku = substr($sku, 1);
        }
        if ($sku === '' || mb_strlen($sku) > 255 || preg_match('/\p{Cc}/u', $sku)) {
            return 'sku';
        }

        $quantity = (string) $fields[1];
        if (! preg_match('/\A[1-9][0-9]{0,9}\z/', $quantity) || (int) $quantity > PriceListTierWriteRules::MAX_QUANTITY) {
            return 'quantity';
        }

        $price = (string) $fields[2];
        if ($price !== '' && ! preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $price)) {
            return 'price';
        }

        return ['sku' => $sku, 'min_quantity' => (int) $quantity, 'price' => $price === '' ? null : bcadd($price, '0', 2)];
    }

    private function resolve(array $records, int $tenantId, bool $allowsPercentage, callable $recordError): array
    {
        $variants = collect();
        $skus = array_unique(array_column($records, 'sku'));
        foreach (array_chunk($skus, 300) as $chunk) {
            $variants = $variants->union($this->repository->variantsForSkus($tenantId, $chunk)->keyBy('sku'));
        }

        $items = [];
        $keys = [];
        $vendors = [];
        foreach ($records as $line => $row) {
            $variant = $variants->get($row['sku']);
            if ($variant === null) {
                $recordError($line, 'unknown-sku');

                continue;
            }

            $vendorId = $variant->vendor_id;
            if ($row['price'] === null && (! $allowsPercentage || $row['min_quantity'] !== 1 || $vendorId !== null)) {
                $recordError($line, 'percentage-row');

                continue;
            }
            if ($vendorId !== null && ! ($vendors[$vendorId] ??= $this->commercePolicy->canSellVendor($tenantId, (int) $vendorId))) {
                $recordError($line, 'unavailable-sku');

                continue;
            }

            $key = $variant->id.':'.$row['min_quantity'];
            if (isset($keys[$key])) {
                $recordError($line, 'duplicate-break');

                continue;
            }
            $keys[$key] = true;
            $items[] = ['variant_id' => (int) $variant->id, 'min_quantity' => $row['min_quantity'], 'price' => $row['price']];
        }

        return $items;
    }

    public function write(Collection $rows): string
    {
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the CSV export stream.');
        }

        try {
            fputcsv($stream, self::HEADER, ',', '"', '');
            foreach ($rows as $row) {
                $sku = (string) $row->sku;
                // Preserve literal SKU prefixes when a spreadsheet opens the export.
                if (preg_match(self::UNSAFE_SKU_PREFIX, $sku)) {
                    $sku = "'".$sku;
                }
                fputcsv($stream, [$sku, $row->min_quantity, $row->price === null ? '' : bcadd((string) $row->price, '0', 2)], ',', '"', '');
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Unable to read the CSV export stream.');
            }

            return $csv;
        } finally {
            fclose($stream);
        }
    }
}
