# Laravel Vault

Laravel Vault keeps local development secrets out of your project tree and injects them into outbound HTTP request headers at send time.

Instead of committing plaintext values to `.env`, you keep explicit placeholders like `vault:OPENAI_API_KEY` in request headers and let the local vault broker resolve the real value only when the request is dispatched.

## Installation

Install the package with Composer:

```bash
composer require laravel/vault
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag=vault-config
```

## Quickstart

Store a secret and swap its `.env` value for a placeholder:

```bash
php artisan vault:put OPENAI_API_KEY
```

Enable the transport:

```dotenv
VAULT_ENABLED=true
```

Start the local vault broker:

```bash
php artisan vault:serve
```

When enabled, Laravel Vault installs a terminal HTTP transport for Laravel's HTTP client. Laravel still builds, fakes, records, and dispatches the original upstream request normally; only the final network send is handed to the local broker when a request header still contains a `vault:` placeholder. The application process never receives the plaintext secret.

Then use Laravel's HTTP client exactly as you always would:

```php
use Illuminate\Support\Facades\Http;

Http::withToken(config('services.openai.key'))
    ->post('https://api.openai.com/v1/responses', [
        'model' => 'gpt-4.1-mini',
        'input' => 'Hello',
    ]);
```

## Configuration

`config/vault.php` exposes:

- `enabled` — whether the terminal HTTP transport can hand requests with header placeholders to the local vault broker
- `path` — the vault directory (defaults to `$XDG_CONFIG_HOME/laravel-vault`, falling back to `~/.config/laravel-vault`)
- `host` / `port` — the loopback address the broker binds to (defaults to `127.0.0.1:3859`)
- `key.path` — override the location of the encryption key file
- `key.keychain` — the macOS Keychain service name

## Encryption Key

The vault resolves its encryption key from the first available store:

1. **macOS Keychain** (service: `VAULT_KEYCHAIN`, default `laravel-vault`)
2. **Environment variable** (`VAULT_KEY`)
3. **File on disk** (`VAULT_KEY_PATH`, defaults to `<path>/key`)

If no key is found, one is generated and saved to the first writable store.

## Commands

- `php artisan vault:put {name?}` — store or update a secret
- `php artisan vault:forget {name?}` — remove a secret and clear its `.env` value
- `php artisan vault:list` — list the secrets currently in the vault
- `php artisan vault:serve` — start the local vault broker

## Security

Laravel Vault is designed to harden local development. It keeps plaintext secrets out of your project and out of the Laravel application process by resolving header placeholders in the local broker at terminal send time. This version only inspects and rewrites HTTP headers. It is not a replacement for production secrets management or host compromise defenses.

## Upstream Requests

When the broker resolves a placeholder, it forwards the rewritten request upstream using the system cURL defaults: the operating system's default CA bundle, no configured HTTP(S) proxy, and no custom TLS options. If your environment needs a corporate CA or outbound proxy, configure it at the OS level — there is no per-request override in v1.

## Contributing

Please see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

Laravel Vault is open-sourced software licensed under the [MIT license](LICENSE.md).
