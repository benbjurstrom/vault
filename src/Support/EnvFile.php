<?php

declare(strict_types=1);

namespace Laravel\Vault\Support;

use RuntimeException;

final readonly class EnvFile
{
    public function __construct(private string $path) {}

    public function get(string $key): ?string
    {
        if (! is_file($this->path)) {
            return null;
        }

        $content = (string) file_get_contents($this->path);
        $pattern = '/^\s*'.preg_quote($key, '/').'\s*=\s*(.*)$/m';

        if (preg_match($pattern, $content, $matches) !== 1) {
            return null;
        }

        $value = trim($matches[1]);

        return $value === '' ? '' : $this->unquote($value);
    }

    public function set(string $key, string $value): void
    {
        $line = sprintf('%s=%s', $key, $value);

        if (! is_file($this->path)) {
            $this->write($line.PHP_EOL);

            return;
        }

        $content = (string) file_get_contents($this->path);
        $pattern = '/^\s*'.preg_quote($key, '/').'\s*=.*$/m';

        if (preg_match($pattern, $content) === 1) {
            $this->write((string) preg_replace($pattern, $line, $content, 1));

            return;
        }

        if ($content !== '' && ! str_ends_with($content, PHP_EOL)) {
            $content .= PHP_EOL;
        }

        $this->write($content.$line.PHP_EOL);
    }

    public function forget(string $key): void
    {
        $this->set($key, '');
    }

    private function write(string $contents): void
    {
        $directory = dirname($this->path);

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        if (file_put_contents($this->path, $contents) === false) {
            throw new RuntimeException(sprintf('Unable to write the env file at %s.', $this->path));
        }
    }

    private function unquote(string $value): string
    {
        if (strlen($value) < 2) {
            return $value;
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];

        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            return substr($value, 1, -1);
        }

        return $value;
    }
}
