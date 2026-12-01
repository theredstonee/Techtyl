<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier};

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\Links;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\Announcement;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary;

class Settings
{
    public const MEDIA_RECORD = 'media';

    public const USER_TABLE = 'techtyl_user_settings';

    private static ?array $loaded = null;

    private static function load(): array
    {
        if (self::$loaded === null) {
            self::$loaded = app(BlueprintClientLibrary::class)
                ->dbGetMany(Design::TABLE, [Design::RECORD, Limits::RECORD, self::MEDIA_RECORD, Announcement::RECORD, Links::RECORD]);
        }

        return self::$loaded;
    }

    public static function flush(): void
    {
        self::$loaded = null;
    }

    public static function design(): array
    {
        $stored = self::load()[Design::RECORD] ?? null;

        return Design::fromStored(is_string($stored) ? $stored : null);
    }

    public static function limits(): array
    {
        return Limits::fromStored(self::load()[Limits::RECORD] ?? null);
    }

    public static function announcement(): array
    {
        return Announcement::fromStored(self::load()[Announcement::RECORD] ?? null);
    }

    public static function links(): array
    {
        return Links::fromStored(self::load()[Links::RECORD] ?? null);
    }

    public static function media(): array
    {
        $stored = self::load()[self::MEDIA_RECORD] ?? null;
        $decoded = is_string($stored) ? json_decode($stored, true) : null;
        $file = is_array($decoded) ? ($decoded['background_file'] ?? '') : '';

        return ['background_file' => Media::isName($file) ? $file : ''];
    }

    public static function effectiveFor(?int $userId): array
    {
        $admin = self::design();
        $limits = self::limits();
        $permissions = Limits::permissions($limits);
        $own = [];
        $ownBackground = '';

        if ($userId !== null) {
            $row = DB::table(self::USER_TABLE)->where('user_id', $userId)->first(['design', 'background_file']);
            if ($row !== null) {
                $decoded = json_decode((string) $row->design, true);
                $own = Design::partial(is_array($decoded) ? $decoded : []);
                $ownBackground = Media::url($row->background_file);
            }
        }

        return [
            'design' => Design::effective($admin, $own, $permissions, $ownBackground),
            'own' => $own,
            'own_background' => $ownBackground,
            'permissions' => $permissions,
            'limits' => $limits,
        ];
    }

    // Fuer den Wrapper: darf nie eine Seite zerlegen
    public static function designForPage(?int $userId): array
    {
        try {
            return self::effectiveFor($userId)['design'];
        } catch (\Throwable $e) {
            Log::warning('techtyl: wirksames Design nicht lesbar, Standard wird verwendet', ['error' => $e->getMessage()]);
        }
        try {
            return self::design();
        } catch (\Throwable $e) {
            return Design::defaults();
        }
    }
}
