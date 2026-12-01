<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Account;

use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary;

class AccountSettings
{
    public const TABLE = '{identifier}';
    public const RECORD = 'account_settings';

    private const FLAGS = ['uploads', 'gravatar', 'names'];

    private static ?array $loaded = null;

    public static function defaults(): array
    {
        return ['uploads' => true, 'gravatar' => false, 'names' => false];
    }

    public static function sanitize(array $input): array
    {
        $out = self::defaults();
        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $input)) {
                $out[$flag] = filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $out;
    }

    public static function get(): array
    {
        if (self::$loaded === null) {
            try {
                $stored = app(BlueprintClientLibrary::class)->dbGet(self::TABLE, self::RECORD, '{}');
                $decoded = is_string($stored) ? json_decode($stored, true) : null;
                self::$loaded = self::sanitize(is_array($decoded) ? $decoded : []);
            } catch (\Throwable $e) {
                self::$loaded = self::defaults();
            }
        }

        return self::$loaded;
    }

    // Unbekannte Schluessel werden verworfen
    public static function save(array $input): void
    {
        $merged = self::sanitize(array_merge(self::get(), $input));
        app(BlueprintClientLibrary::class)->dbSet(self::TABLE, self::RECORD, json_encode($merged));
        self::$loaded = null;
    }
}
