<?php

declare(strict_types=1);

$root = dirname(__DIR__).'/tests/Feature';
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$changed = 0;

foreach ($files as $file) {
    if (! $file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $path = $file->getPathname();
    $source = file_get_contents($path);
    if ($source === false || ! str_contains($source, 'fillForm')) {
        continue;
    }

    $updated = preg_replace_callback(
        '/(?<chain>(?:\$\w+)?->)fillForm\(\s*\[((?:[^[\]]|\[(?:[^[\]]|\[[^]]*])*)*)\]\s*(?:,\s*[\'"][^\'"]+[\'"])?\s*\)/s',
        static function (array $matches): string {
            $chain = $matches[1];
            $body = $matches[2];
            $sets = [];

            if (preg_match_all(
                "/\s*['\"]([^'\"]+)['\"]\s*=>\s*((?:[^,](?![,\]]))*|\[[^\]]*\])\s*,?/s",
                $body,
                $fields,
                PREG_SET_ORDER,
            )) {
                foreach ($fields as $field) {
                    $key = $field[1];
                    $value = trim($field[2]);
                    $path = str_contains($key, '.') ? $key : "data.{$key}";
                    $sets[] = "{$chain}set('{$path}', {$value})";
                }
            }

            return $sets === [] ? $matches[0] : implode("\n        ", $sets);
        },
        $source,
    );

    if ($updated !== null && $updated !== $source) {
        file_put_contents($path, $updated);
        $changed++;
        echo "Updated: {$path}\n";
    }
}

echo "Files updated: {$changed}\n";