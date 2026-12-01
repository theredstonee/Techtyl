<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Account;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\ImageRejected;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\ImageProcessor;

class Avatar
{
    public const TABLE = 'techtyl_account_avatars';
    public const STORAGE_PATH = '.extensions/{identifier}/avatars';
    public const URL_PREFIX = '/api/client/extensions/{identifier}/account/avatars/';

    public const SIZE = 256;

    public const PALETTE = ['#f0a33b', '#5fc4b0', '#f0857a', '#9fd67e', '#b49cf0', '#6fb3ee', '#e7c66a', '#ee8fb4'];
    public const INK = '#10161b';

    private const TYPES = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    private const NAME_PATTERN = '/^[a-f0-9]{40}\.(webp|jpg|png)$/';

    private static array $cache = [];

    public static function disk(): Filesystem
    {
        return Storage::build([
            'driver' => 'local',
            'root' => storage_path(self::STORAGE_PATH),
            'visibility' => 'private',
            'throw' => false,
        ]);
    }

    public static function url(int $userId): ?string
    {
        if (!array_key_exists($userId, self::$cache)) {
            self::forUsers([$userId]);
        }

        return self::$cache[$userId] ?? null;
    }

    public static function forUsers(array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        $rows = self::rows($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = isset($rows[$id]) ? self::urlFromRow($rows[$id]) : null;
            self::$cache[$id] = $out[$id];
        }

        return $out;
    }

    public static function describe(int $userId): array
    {
        return self::describeMany([$userId])[$userId] ?? ['url' => null, 'initials' => '?', 'color' => self::PALETTE[0]];
    }

    public static function describeMany(array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (self::rows($ids) as $id => $row) {
            $url = self::urlFromRow($row);
            self::$cache[$id] = $url;
            $out[$id] = [
                'url' => $url,
                'initials' => self::initials((string) $row->name_first, (string) $row->name_last, (string) $row->username),
                'color' => self::color(self::seed((string) $row->name_first, (string) $row->name_last, (string) $row->username)),
            ];
        }

        return $out;
    }

    public static function preload(iterable $users): void
    {
        $ids = [];
        foreach ($users as $user) {
            if (isset($user->id)) {
                $ids[] = (int) $user->id;
            }
        }
        try {
            self::forUsers($ids);
        } catch (\Throwable $e) {
            Log::warning('techtyl account: Profilbilder nicht lesbar', ['error' => $e->getMessage()]);
        }
    }

    public static function html(mixed $user, int $px = 20, string $class = ''): string
    {
        $px = max(12, min(160, $px));
        $first = (string) ($user->name_first ?? '');
        $last = (string) ($user->name_last ?? '');
        $username = (string) ($user->username ?? '');
        $url = null;
        try {
            $url = isset($user->id) ? self::url((int) $user->id) : null;
        } catch (\Throwable $e) {
            Log::warning('techtyl account: Profilbild nicht lesbar', ['error' => $e->getMessage()]);
        }

        $initials = self::initials($first, $last, $username);
        $style = sprintf(
            'position:relative;display:inline-flex;align-items:center;justify-content:center;width:%1$dpx;height:%1$dpx;'
            . 'border-radius:50%%;overflow:hidden;vertical-align:middle;background:%2$s;color:%3$s;'
            . 'font:600 %4$dpx/1 system-ui,sans-serif;letter-spacing:0;user-select:none;',
            $px,
            self::color(self::seed($first, $last, $username)),
            self::INK,
            max(7, (int) round($px * 0.4)),
        );
        $image = $url === null ? '' : sprintf(
            '<img src="%s" alt="" loading="lazy" style="position:absolute;inset:0;width:100%%;height:100%%;object-fit:cover;margin:0;border:0;border-radius:0;">',
            e($url),
        );

        return sprintf(
            '<span class="%s" style="%s" title="%s" aria-hidden="true">%s%s</span>',
            e(trim('techtyl-avatar ' . $class)),
            $style,
            e(trim($first . ' ' . $last) ?: $username),
            e($initials),
            $image,
        );
    }

    public static function initials(string $first, string $last, string $username = ''): string
    {
        $pick = fn (string $value) => mb_strtoupper(mb_substr(trim($value), 0, 1));
        $out = $pick($first) . $pick($last);
        if ($out === '') {
            $out = mb_strtoupper(mb_substr(trim($username), 0, 2));
        }

        return $out !== '' ? $out : '?';
    }

    // Grundlage der Farbe: der Name, sonst der Benutzername (gleiche Regel wie im Browser)
    public static function seed(string $first, string $last, string $username = ''): string
    {
        $name = mb_strtolower(trim(trim($first) . ' ' . trim($last)));

        return $name !== '' ? $name : mb_strtolower(trim($username));
    }

    public static function color(string $seed): string
    {
        $hash = 0x811C9DC5;
        $length = strlen($seed);
        for ($i = 0; $i < $length; ++$i) {
            $hash ^= ord($seed[$i]);
            $hash = ($hash * 0x01000193) & 0xFFFFFFFF;
        }

        return self::PALETTE[$hash % count(self::PALETTE)];
    }

    // Dateien

    public static function store(string $path): string
    {
        $clean = ImageProcessor::process($path, 'banner');

        $source = @imagecreatefromstring($clean['data']);
        if (!$source instanceof \GdImage) {
            throw new ImageRejected('Das Bild konnte nicht verarbeitet werden.');
        }
        try {
            $width = imagesx($source);
            $height = imagesy($source);
            $side = min($width, $height);
            $x = intdiv($width - $side, 2);
            $y = intdiv($height - $side, 2);

            [$ext] = ImageProcessor::outputFormat();
            $target = imagecreatetruecolor(self::SIZE, self::SIZE);
            if (!$target instanceof \GdImage) {
                throw new ImageRejected('Das Bild konnte nicht verarbeitet werden.');
            }
            if ($ext === 'jpg') {
                imagefill($target, 0, 0, imagecolorallocate($target, 16, 22, 27));
                imagealphablending($target, true);
            } else {
                imagealphablending($target, false);
                imagesavealpha($target, true);
                imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
            }
            imagecopyresampled($target, $source, 0, 0, $x, $y, self::SIZE, self::SIZE, $side, $side);

            ob_start();
            try {
                $written = match ($ext) {
                    'webp' => imagewebp($target, null, 86),
                    'jpg' => imagejpeg($target, null, 88),
                    default => imagepng($target, null, 9),
                };
            } finally {
                $data = (string) ob_get_clean();
            }
            if (!$written || $data === '') {
                throw new ImageRejected('Das Bild konnte nicht verarbeitet werden.');
            }
        } finally {
            unset($source, $target);
        }

        $name = bin2hex(random_bytes(20)) . '.' . $ext;
        if (!self::disk()->put($name, $data)) {
            throw new \RuntimeException('Schreiben nach storage/' . self::STORAGE_PATH . ' fehlgeschlagen.');
        }

        return $name;
    }

    public static function find(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{40}$/', $token) !== 1) {
            return null;
        }
        foreach (self::TYPES as $ext => $mime) {
            $relative = $token . '.' . $ext;
            if (self::disk()->exists($relative)) {
                return ['path' => self::disk()->path($relative), 'mime' => $mime];
            }
        }

        return null;
    }

    public static function delete(mixed $name): void
    {
        if (!is_string($name) || preg_match(self::NAME_PATTERN, $name) !== 1) {
            return;
        }
        try {
            self::disk()->delete($name);
        } catch (\Throwable $e) {
            Log::warning('techtyl account: Profilbild konnte nicht geloescht werden', ['error' => $e->getMessage()]);
        }
    }

    public static function prune(): int
    {
        $used = array_flip(DB::table(self::TABLE)->pluck('file')->all());
        $removed = 0;
        foreach (self::disk()->files() as $relative) {
            $name = basename($relative);
            if (isset($used[$name]) || self::disk()->lastModified($relative) > time() - 3600) {
                continue;
            }
            self::disk()->delete($relative);
            ++$removed;
        }

        return $removed;
    }

    // intern

    private static function ids(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $out[(int) $id] = (int) $id;
            }
        }

        return array_values($out);
    }

    private static function rows(array $ids): array
    {
        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $found = DB::table('users')
                ->leftJoin(self::TABLE . ' as avatars', 'avatars.user_id', '=', 'users.id')
                ->whereIn('users.id', $chunk)
                ->get(['users.id', 'users.email', 'users.username', 'users.name_first', 'users.name_last', 'avatars.file']);
            foreach ($found as $row) {
                $rows[(int) $row->id] = $row;
            }
        }

        return $rows;
    }

    private static function urlFromRow(object $row): ?string
    {
        $file = $row->file ?? null;
        if (is_string($file) && preg_match(self::NAME_PATTERN, $file) === 1) {
            return self::URL_PREFIX . substr($file, 0, 40);
        }
        if (AccountSettings::get()['gravatar'] && is_string($row->email ?? null) && $row->email !== '') {
            return 'https://www.gravatar.com/avatar/' . md5(mb_strtolower(trim($row->email))) . '?s=' . self::SIZE . '&d=blank';
        }

        return null;
    }
}
