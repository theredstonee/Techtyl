<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Tools;

use Pterodactyl\Models\Egg;
use Illuminate\Support\Facades\Log;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary;

// The allow-list is egg ids, never a free id from the browser
final class SoftwarePolicy
{
    public const TABLE = 'techtyl';

    public const RECORD = 'tools_switch';

    private static ?array $loaded = null;

    public static function enabled(): bool
    {
        return self::all()['enabled'];
    }

    public static function allowedIds(): array
    {
        return self::all()['eggs'];
    }

    public static function all(): array
    {
        if (self::$loaded === null) {
            $decoded = null;
            try {
                $stored = app(BlueprintClientLibrary::class)->dbGet(self::TABLE, self::RECORD, '');
                $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;
            } catch (\Throwable $e) {
                Log::warning('techtyl tools: software switch settings unreadable', ['error' => substr($e->getMessage(), 0, 200)]);
            }
            self::$loaded = self::normalize(is_array($decoded) ? $decoded : []);
        }

        return self::$loaded;
    }

    public static function save(array $input): void
    {
        $clean = self::normalize($input);
        $known = [];
        foreach (self::choices() as $choice) {
            $known[] = $choice['id'];
        }
        $clean['eggs'] = array_values(array_intersect($clean['eggs'], $known));
        app(BlueprintClientLibrary::class)->dbSet(self::TABLE, self::RECORD, json_encode($clean));
        self::$loaded = $clean;
    }

    public static function flush(): void
    {
        self::$loaded = null;
    }

    public static function eggFor(string $loader): ?Egg
    {
        if (!in_array($loader, ServerTypes::SOFTWARE, true)) {
            return null;
        }

        return self::eggsByLoader()[$loader] ?? null;
    }

    public static function eggsByLoader(): array
    {
        if (!self::enabled()) {
            return [];
        }
        $ids = self::allowedIds();
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach (Egg::query()->with(['variables', 'nest'])->whereIn('id', $ids)->orderBy('id')->get() as $egg) {
            $type = ServerTypes::forEgg($egg)['type'];
            if (!in_array($type, ServerTypes::SOFTWARE, true) || isset($map[$type])) {
                continue;
            }
            $map[$type] = $egg;
        }

        return $map;
    }

    // The type is the effective mapping: an admin row wins, otherwise the suggestion
    public static function choices(): array
    {
        $list = [];
        foreach (Egg::query()->with(['variables', 'nest'])->get() as $egg) {
            $type = ServerTypes::forEgg($egg)['type'];
            if (!in_array($type, ServerTypes::SOFTWARE, true)) {
                continue;
            }
            $list[] = [
                'id' => (int) $egg->id,
                'name' => (string) $egg->name,
                'nest' => (string) ($egg->nest->name ?? ''),
                'type' => $type,
                'label' => ServerTypes::label($type),
            ];
        }
        usort($list, fn ($a, $b) => [$a['nest'], $a['name'], $a['id']] <=> [$b['nest'], $b['name'], $b['id']]);

        return $list;
    }

    public static function normalize(array $input): array
    {
        $flag = $input['enabled'] ?? false;
        $eggs = [];
        foreach (is_array($input['eggs'] ?? null) ? $input['eggs'] : [] as $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                continue;
            }
            $id = (int) $id;
            if ($id > 0 && $id <= 1000000000) {
                $eggs[$id] = $id;
            }
            if (count($eggs) >= 500) {
                break;
            }
        }
        $eggs = array_values($eggs);
        sort($eggs);

        return [
            'enabled' => $flag === true || $flag === 1 || $flag === '1',
            'eggs' => $eggs,
        ];
    }
}
