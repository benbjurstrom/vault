<?php

declare(strict_types=1);

namespace Laravel\Vault;

use RuntimeException;

final readonly class Secret
{
    /**
     * @param  list<string>  $allowedHosts
     */
    public function __construct(
        public string $name,
        public string $ciphertext,
        public array $allowedHosts,
        public string $fingerprint,
        public string $createdAt,
        public string $updatedAt,
    ) {}

    public function shortFingerprint(int $length = 12): string
    {
        $hash = str_starts_with($this->fingerprint, 'sha256:')
            ? substr($this->fingerprint, 7)
            : $this->fingerprint;

        return 'sha256:'.substr($hash, 0, $length);
    }

    /**
     * @return array{name: string, ciphertext: string, allowed_hosts: list<string>, fingerprint: string, created_at: string, updated_at: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'ciphertext' => $this->ciphertext,
            'allowed_hosts' => $this->allowedHosts,
            'fingerprint' => $this->fingerprint,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['name', 'ciphertext', 'fingerprint', 'created_at', 'updated_at'] as $required) {
            if (! isset($data[$required]) || ! is_string($data[$required])) {
                throw new RuntimeException('Vault secret metadata is malformed.');
            }
        }

        $allowedHosts = [];

        if (isset($data['allowed_hosts']) && is_array($data['allowed_hosts'])) {
            foreach ($data['allowed_hosts'] as $host) {
                if (is_string($host)) {
                    $allowedHosts[] = $host;
                }
            }
        }

        /** @var string $name */
        $name = $data['name'];
        /** @var string $ciphertext */
        $ciphertext = $data['ciphertext'];
        /** @var string $fingerprint */
        $fingerprint = $data['fingerprint'];
        /** @var string $createdAt */
        $createdAt = $data['created_at'];
        /** @var string $updatedAt */
        $updatedAt = $data['updated_at'];

        return new self(
            name: $name,
            ciphertext: $ciphertext,
            allowedHosts: $allowedHosts,
            fingerprint: $fingerprint,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }
}
