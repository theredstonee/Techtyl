<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier};

use Illuminate\Http\Request;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary;

class Modules
{
    public const RECORD = 'modules';

    public const ALL = [
        'tickets' => ['Tickets', 'Tickets', 'Nutzer eroeffnen Support-Tickets, das Team antwortet im Admin-Bereich.'],
        'billing' => ['Billing', 'Abrechnung', 'Server-Abos und aufladbares Guthaben ueber Stripe.'],
        'auth' => ['Auth', 'Registrierung und Anmeldung', 'Registrierung mit E-Mail-Bestaetigung, Turnstile, Einladungscodes, Discord und Google.'],
        'tools' => ['Tools', 'Server-Werkzeuge', 'Plugins, Mods, Modpacks, Versionen, Spieler, Welten, Eigenschaften und Logs.'],
        'assistant' => ['Assistant', 'KI-Assistent', 'Erklaert Konsole und Fehler, mit frei waehlbarem KI-Anbieter.'],
    ];

    private static ?array $states = null;

    public static function exists(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    public static function states(): array
    {
        if (self::$states === null) {
            $states = array_fill_keys(array_keys(self::ALL), false);
            try {
                $stored = app(BlueprintClientLibrary::class)->dbGet(Design::TABLE, self::RECORD, '{}');
                $decoded = is_string($stored) ? json_decode($stored, true) : null;
                if (is_array($decoded)) {
                    foreach ($states as $key => $unused) {
                        $states[$key] = ($decoded[$key] ?? false) === true;
                    }
                }
            } catch (\Throwable $e) {
            }
            self::$states = $states;
        }

        return self::$states;
    }

    public static function enabled(string $key): bool
    {
        return self::states()[$key] ?? false;
    }

    public static function encode(array $input): string
    {
        $states = [];
        foreach (array_keys(self::ALL) as $key) {
            $states[$key] = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        self::$states = null;

        return json_encode($states);
    }

    public static function directory(string $key): string
    {
        return base_path('app/BlueprintFramework/Extensions/{identifier}/Modules/' . self::ALL[$key][0]);
    }

    public static function adminClass(string $key): ?string
    {
        if (!self::exists($key)) {
            return null;
        }
        $class = __NAMESPACE__ . '\\Modules\\' . self::ALL[$key][0] . '\\Admin';

        return class_exists($class) ? $class : null;
    }

    public static function adminData(string $key): array
    {
        $class = self::adminClass($key);

        return $class !== null ? (array) $class::data() : [];
    }

    public static function adminHandle(string $key, Request $request, string $action): string
    {
        $class = self::adminClass($key);
        abort_if($class === null, 404);

        return (string) $class::handle($request, $action);
    }

    public static function routes(string $kind): void
    {
        foreach (array_keys(self::ALL) as $key) {
            $file = self::directory($key) . '/routes.' . $kind . '.php';
            if (is_file($file)) {
                \Illuminate\Support\Facades\Route::prefix('/' . $key)
                    ->middleware(Http\ModuleEnabled::class . ':' . $key)
                    ->group($file);
            }
        }
    }
}
