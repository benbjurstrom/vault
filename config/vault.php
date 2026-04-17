<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Vault Enabled
    |--------------------------------------------------------------------------
    |
    | When enabled, Laravel's HTTP client will route outbound requests with
    | "vault:" placeholders in their headers through the local vault server,
    | which resolves the placeholders before the request is sent.
    |
    */

    'enabled' => env('VAULT_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Vault Path
    |--------------------------------------------------------------------------
    |
    | Where the encrypted vault file and, by default, the encryption key live
    | on disk. The path is kept outside of the project so the secrets are not
    | accidentally committed to version control. The default follows the XDG
    | Base Directory Specification, honoring XDG_CONFIG_HOME when set.
    |
    */

    'path' => env(
        'VAULT_PATH',
        rtrim((string) (getenv('XDG_CONFIG_HOME') ?: ((getenv('HOME') ?: '.').'/.config')), '/').'/laravel-vault',
    ),

    /*
    |--------------------------------------------------------------------------
    | Vault Server
    |--------------------------------------------------------------------------
    |
    | The host and port the local vault server listens on. The HTTP client
    | middleware uses these same values to forward outbound requests. Only
    | loopback addresses are permitted. The default port (3859) is in the
    | IANA-unassigned user range and unlikely to collide with common dev tools.
    |
    */

    'host' => env('VAULT_HOST', '127.0.0.1'),

    'port' => (int) env('VAULT_PORT', 3859),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | The vault resolves its encryption key from the following stores, in
    | order: the macOS Keychain, the VAULT_KEY environment variable, and a
    | file on disk. When no key is found, one is generated and stored in the
    | first writable store.
    |
    */

    'key' => [
        'path' => env('VAULT_KEY_PATH'),
        'keychain' => env('VAULT_KEYCHAIN', 'laravel-vault'),
    ],

];
