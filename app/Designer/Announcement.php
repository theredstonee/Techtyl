<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer;

// HTML wird nie erzeugt oder durchgelassen
class Announcement
{
    public const RECORD = 'announcement';

    public const TEXT_MAX = 600;
    public const MAX_LINES = 6;

    public const KINDS = ['info', 'neu', 'erfolg', 'warnung', 'wartung'];
    public const ICONS = ['megafon', 'info', 'stern', 'rakete', 'werkzeug', 'warnung', 'herz', 'kalender', 'glocke', 'geschenk'];
    public const POSITIONS = ['karte', 'leiste', 'schwebend'];

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'text' => '',
            'kind' => 'info',
            'icon' => 'megafon',
            'position' => 'karte',
            'dismissible' => true,
        ];
    }

    public static function rules(string $prefix): array
    {
        return [
            $prefix . 'enabled' => ['sometimes', 'boolean'],
            $prefix . 'text' => ['sometimes', 'nullable', 'string', 'max:' . (self::TEXT_MAX + 100)],
            $prefix . 'kind' => ['sometimes', 'string', 'in:' . implode(',', self::KINDS)],
            $prefix . 'icon' => ['sometimes', 'string', 'in:' . implode(',', self::ICONS)],
            $prefix . 'position' => ['sometimes', 'string', 'in:' . implode(',', self::POSITIONS)],
            $prefix . 'dismissible' => ['sometimes', 'boolean'],
        ];
    }

    public static function sanitize(array $input): array
    {
        $d = self::defaults();
        $pick = static fn (string $key, array $allowed) => in_array($input[$key] ?? null, $allowed, true) ? $input[$key] : $d[$key];

        return [
            'enabled' => filter_var($input['enabled'] ?? $d['enabled'], FILTER_VALIDATE_BOOLEAN),
            'text' => Clean::block($input['text'] ?? '', self::TEXT_MAX, self::MAX_LINES),
            'kind' => $pick('kind', self::KINDS),
            'icon' => $pick('icon', self::ICONS),
            'position' => $pick('position', self::POSITIONS),
            'dismissible' => filter_var($input['dismissible'] ?? $d['dismissible'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public static function fromStored(mixed $stored): array
    {
        $decoded = is_string($stored) ? json_decode($stored, true) : null;

        return self::sanitize(is_array($decoded) ? $decoded : []);
    }

    public static function forClient(array $announcement): ?array
    {
        $announcement = self::sanitize($announcement);
        if (!$announcement['enabled'] || $announcement['text'] === '') {
            return null;
        }
        unset($announcement['enabled']);
        $announcement['revision'] = substr(hash('sha256', json_encode($announcement)), 0, 16);

        return $announcement;
    }
}
