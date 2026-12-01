<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Tools;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\I18n;

final class ServerTypes
{
    public const TABLE = 'techtyl_tools_egg_types';

    public const NONE = 'none';

    public const TYPES = [
        'paper' => 'Paper',
        'purpur' => 'Purpur',
        'folia' => 'Folia',
        'vanilla' => 'Vanilla',
        'fabric' => 'Fabric',
        'forge' => 'Forge',
        'neoforge' => 'NeoForge',
        'velocity' => 'Velocity',
        'other' => 'Minecraft',
        'none' => '-',
    ];

    public const CONTENT = [
        'paper' => ['kind' => 'plugin', 'directory' => 'plugins', 'loaders' => ['paper', 'spigot', 'bukkit']],
        'purpur' => ['kind' => 'plugin', 'directory' => 'plugins', 'loaders' => ['purpur', 'paper', 'spigot', 'bukkit']],
        'folia' => ['kind' => 'plugin', 'directory' => 'plugins', 'loaders' => ['folia']],
        'velocity' => ['kind' => 'plugin', 'directory' => 'plugins', 'loaders' => ['velocity']],
        'fabric' => ['kind' => 'mod', 'directory' => 'mods', 'loaders' => ['fabric']],
        'forge' => ['kind' => 'mod', 'directory' => 'mods', 'loaders' => ['forge']],
        'neoforge' => ['kind' => 'mod', 'directory' => 'mods', 'loaders' => ['neoforge']],
    ];

    public const VERSION_SWITCH = ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'velocity', 'forge', 'neoforge'];
    public const VERSION_PLANNED = [];

    // Loader, die ein Nutzer als Software waehlen darf
    public const SOFTWARE = ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'forge', 'neoforge'];

    public const PLUGIN_LOADERS = ['paper', 'purpur', 'folia'];

    public const MOD_LOADERS = ['fabric', 'forge', 'neoforge'];

    public const TOOLS = [
        'content' => ['paper', 'purpur', 'folia', 'velocity', 'fabric', 'forge', 'neoforge'],
        'versions' => ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'velocity', 'forge', 'neoforge'],
        'players' => ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'forge', 'neoforge', 'other'],
        'worlds' => ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'forge', 'neoforge', 'other'],
        'properties' => ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'forge', 'neoforge', 'other'],
        'logs' => ['paper', 'purpur', 'folia', 'vanilla', 'fabric', 'forge', 'neoforge', 'velocity', 'other'],
    ];

    private static ?array $assigned = null;

    public static function isType(mixed $type): bool
    {
        return is_string($type) && isset(self::TYPES[$type]);
    }

    public static function label(string $type): string
    {
        if (!isset(self::TYPES[$type]) || in_array($type, ['velocity', 'other', 'none'], true)) {
            return I18n::t('tools.type_' . (isset(self::TYPES[$type]) ? $type : 'none'));
        }

        return self::TYPES[$type];
    }

    public static function labels(): array
    {
        $labels = [];
        foreach (array_keys(self::TYPES) as $type) {
            $labels[$type] = self::label($type);
        }

        return $labels;
    }

    public static function assigned(): array
    {
        if (self::$assigned === null) {
            self::$assigned = [];
            try {
                foreach (DB::table(self::TABLE)->pluck('type', 'egg_id') as $eggId => $type) {
                    if (self::isType($type)) {
                        self::$assigned[(int) $eggId] = $type;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return self::$assigned;
    }

    public static function flush(): void
    {
        self::$assigned = null;
    }

    public static function forEgg(Egg $egg): array
    {
        $assigned = self::assigned()[$egg->id] ?? null;

        return $assigned !== null
            ? ['type' => $assigned, 'source' => 'admin']
            : ['type' => self::suggest($egg), 'source' => 'auto'];
    }

    public static function forServer(Server $server): array
    {
        return self::forEgg($server->egg);
    }

    public static function toolAvailable(string $tool, string $type): bool
    {
        return in_array($type, self::TOOLS[$tool] ?? [], true);
    }

    public static function suggest(Egg $egg): string
    {
        $name = strtolower((string) $egg->name);
        $variables = $egg->variables->pluck('env_variable')->map(fn ($v) => strtoupper((string) $v))->all();
        $has = fn (string $variable) => in_array($variable, $variables, true);
        $features = is_array($egg->features) ? $egg->features : [];
        $minecraft = in_array('eula', $features, true) || $has('SERVER_JARFILE');

        foreach (['bedrock', 'nukkit', 'pocketmine', 'bungee', 'waterfall', 'sponge', 'quilt', 'geyser'] as $word) {
            if (str_contains($name, $word)) {
                return 'other';
            }
        }
        if (!$minecraft && !preg_match('/minecraft|paper|purpur|folia|fabric|forge|velocity|vanilla/', $name)) {
            return self::NONE;
        }

        foreach (['neoforge' => 'neoforge', 'purpur' => 'purpur', 'folia' => 'folia', 'velocity' => 'velocity', 'fabric' => 'fabric', 'forge' => 'forge', 'paper' => 'paper', 'vanilla' => 'vanilla'] as $word => $type) {
            if (str_contains($name, $word)) {
                return $type;
            }
        }

        if ($has('VELOCITY_VERSION')) {
            return 'velocity';
        }
        if ($has('NEOFORGE_VERSION')) {
            return 'neoforge';
        }
        if ($has('FORGE_VERSION')) {
            return 'forge';
        }
        if ($has('FABRIC_VERSION') || $has('LOADER_VERSION')) {
            return 'fabric';
        }
        if ($has('VANILLA_VERSION')) {
            return 'vanilla';
        }
        if ($has('MINECRAFT_VERSION') && $has('BUILD_NUMBER')) {
            return 'paper';
        }

        return $minecraft ? 'other' : self::NONE;
    }

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
