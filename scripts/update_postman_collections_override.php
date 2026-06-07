<?php

declare(strict_types=1);

/**
 * Adds `override` form-data field to import endpoints in Postman collections.
 *
 * Targets:
 * - POST .../import
 * - POST .../import/validate
 *
 * Only when request.body.mode === "formdata" and includes a "file" field.
 * Default value is "true" to preserve current behavior.
 */
const COLLECTION_PATHS = [
    __DIR__.'/../Postman/Admin APIs.postman_collection.json',
    __DIR__.'/../Postman/Tenant APIs.postman_collection.json',
];

$overrideField = [
    'key' => 'override',
    'type' => 'text',
    'value' => 'true',
    'description' => 'Optional (default true). When true, existing rows are updated. When false, existing rows are skipped (no update) and only new rows are created.',
];

foreach (COLLECTION_PATHS as $path) {
    if (! file_exists($path)) {
        fwrite(STDERR, "Missing collection: {$path}\n");
        exit(1);
    }

    $json = file_get_contents($path);
    if ($json === false) {
        fwrite(STDERR, "Failed to read: {$path}\n");
        exit(1);
    }

    $collection = json_decode($json, true);
    if (! is_array($collection)) {
        fwrite(STDERR, "Invalid JSON: {$path}\n");
        exit(1);
    }

    $updated = 0;

    $walk = function (&$node) use (&$walk, &$updated, $overrideField): void {
        if (! is_array($node)) {
            return;
        }

        // Recurse on item arrays.
        if (isset($node['item']) && is_array($node['item'])) {
            foreach ($node['item'] as &$child) {
                $walk($child);
            }
        }

        if (! isset($node['request']) || ! is_array($node['request'])) {
            return;
        }

        $request = &$node['request'];
        $method = strtoupper((string) ($request['method'] ?? ''));
        if ($method !== 'POST') {
            return;
        }

        $urlRaw = '';
        if (isset($request['url']['raw']) && is_string($request['url']['raw'])) {
            $urlRaw = $request['url']['raw'];
        } elseif (isset($request['url']) && is_string($request['url'])) {
            $urlRaw = $request['url'];
        }

        if ($urlRaw === '' || stripos($urlRaw, '/import') === false) {
            return;
        }

        // Only add to import and import/validate endpoints.
        if (! preg_match('~/import(?:/validate)?$~i', $urlRaw)) {
            return;
        }

        if (! isset($request['body']) || ! is_array($request['body'])) {
            return;
        }

        if (($request['body']['mode'] ?? null) !== 'formdata') {
            return;
        }

        $formdata = &$request['body']['formdata'];
        if (! is_array($formdata)) {
            return;
        }

        $hasFile = false;
        $hasOverride = false;
        foreach ($formdata as $field) {
            if (! is_array($field)) {
                continue;
            }
            if (($field['key'] ?? null) === 'file') {
                $hasFile = true;
            }
            if (($field['key'] ?? null) === 'override') {
                $hasOverride = true;
            }
        }

        if (! $hasFile || $hasOverride) {
            return;
        }

        $formdata[] = $overrideField;

        $prefix = "### override\n\n- `override=true` (default): update existing rows\n- `override=false`: do not update existing rows; skip them (creates still happen)\n\n";

        $desc = $request['description'] ?? '';
        if (! is_string($desc)) {
            $desc = '';
        }
        if (stripos($desc, '### override') === false) {
            $request['description'] = $prefix.$desc;
        }

        $updated++;
    };

    $walk($collection);

    $out = json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (! is_string($out)) {
        fwrite(STDERR, "Failed to encode JSON: {$path}\n");
        exit(1);
    }

    $out .= "\n";

    if (file_put_contents($path, $out) === false) {
        fwrite(STDERR, "Failed to write: {$path}\n");
        exit(1);
    }

    fwrite(STDOUT, basename($path).": updated {$updated} requests\n");
}
