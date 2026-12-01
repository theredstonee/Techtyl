<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier};

use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\Clean;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\Motifs;

class Design
{
    public const TABLE = 'techtyl';
    public const RECORD = 'design';

    public const VARIANTS = ['werft', 'papier', 'hafen', 'kiefer'];
    public const NAVIGATION = ['sidebar', 'icons', 'top'];
    public const MOTION = ['aus', 'dezent', 'voll'];
    public const SERVER_LAYOUT = ['raster', 'liste', 'kompakt'];

    // "auto" steht nie im data-Attribut; resolveScene() loest es auf
    public const SCENES = ['contours', 'aurora', 'stars', 'forest', 'harbor', 'grid'];

    private const VARIANT_SCENES = [
        'werft' => 'contours',
        'papier' => 'grid',
        'hafen' => 'harbor',
        'kiefer' => 'forest',
    ];

    public const LOGIN_TITLE_MAX = 60;
    public const LOGIN_SUBTITLE_MAX = 160;

    // Wert von "motif" fuer "bewusst kein Bild" (sonst Schluessel eines mitgelieferten Motivs)
    public const MOTIF_NONE = 'none';

    public const BACKGROUND_NONE = 'none';

    public const GROUPS = [
        'appearance' => ['variant', 'accent', 'radius', 'motion'],
        'layout' => ['navigation', 'server_layout', 'banners', 'banner_height'],
        'background' => ['dim', 'opacity', 'blur', 'motif', 'scene'],
    ];

    public static function userKeys(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function groupOf(string $key): ?string
    {
        foreach (self::GROUPS as $group => $keys) {
            if (in_array($key, $keys, true)) {
                return $group;
            }
        }

        return null;
    }

    public static function rules(): array
    {
        return [
            'variant' => ['string', 'in:' . implode(',', self::VARIANTS)],
            'accent' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'radius' => ['integer', 'min:0', 'max:22'],
            'navigation' => ['string', 'in:' . implode(',', self::NAVIGATION)],
            'server_layout' => ['string', 'in:' . implode(',', self::SERVER_LAYOUT)],
            'motion' => ['string', 'in:' . implode(',', self::MOTION)],
            'banners' => ['boolean'],
            'banner_height' => ['integer', 'min:48', 'max:160'],
            'dim' => ['integer', 'min:0', 'max:90'],
            'opacity' => ['integer', 'min:35', 'max:100'],
            'blur' => ['integer', 'min:0', 'max:24'],
            'motif' => ['string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]{0,39}$/'],
            'scene' => ['string', 'in:' . implode(',', self::sceneValues())],
        ];
    }

    public static function adminRules(string $prefix): array
    {
        $rules = [];
        foreach (self::rules() as $key => $keyRules) {
            if ($key !== 'motif') {
                $rules[$prefix . $key] = array_merge(['required'], $keyRules);
            }
        }
        $rules[$prefix . 'background'] = ['nullable', 'string', 'max:500'];
        $rules[$prefix . 'login_title'] = ['nullable', 'string', 'max:' . (self::LOGIN_TITLE_MAX + 40)];
        $rules[$prefix . 'login_subtitle'] = ['nullable', 'string', 'max:' . (self::LOGIN_SUBTITLE_MAX + 40)];
        $rules[$prefix . 'login_image'] = ['nullable', 'string', 'max:500'];

        return $rules;
    }

    public static function partial(array $input): array
    {
        $clean = self::sanitize($input);
        $out = [];
        foreach (self::userKeys() as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== null) {
                $out[$key] = $clean[$key];
            }
        }

        return $out;
    }

    public static function effective(array $admin, array $own, array $allowed, string $ownBackground = ''): array
    {
        $design = self::sanitize($admin);
        $own = self::partial($own);
        foreach (self::GROUPS as $group => $keys) {
            if (empty($allowed[$group])) {
                continue;
            }
            foreach ($keys as $key) {
                if (array_key_exists($key, $own)) {
                    $design[$key] = $own[$key];
                }
            }
        }
        if (!empty($allowed['background'])) {
            if (self::backgroundUrl($ownBackground) !== '') {
                $design['background'] = self::backgroundUrl($ownBackground);
            } elseif (($own['motif'] ?? '') === self::MOTIF_NONE) {
                $design['background'] = self::BACKGROUND_NONE;
            } elseif (Motifs::exists($own['motif'] ?? null)) {
                $design['background'] = Motifs::url($own['motif']);
            }
        }

        return $design;
    }

    public static function defaults(): array
    {
        return [
            'variant' => 'werft',
            'accent' => '#f0a33b',
            'radius' => 10,
            'navigation' => 'sidebar',
            'server_layout' => 'raster',
            'motion' => 'voll',
            'banners' => true,
            'banner_height' => 96,
            'background' => '',
            'dim' => 55,
            'opacity' => 100,
            'blur' => 0,
            'motif' => '',
            'scene' => 'auto',
            'login_title' => '',
            'login_subtitle' => '',
            'login_image' => '',
        ];
    }

    public static function sanitize(array $input): array
    {
        $d = self::defaults();
        $pick = static fn (string $key, array $allowed) => in_array($input[$key] ?? null, $allowed, true) ? $input[$key] : $d[$key];
        $range = static fn (string $key, int $min, int $max) => is_numeric($input[$key] ?? null)
            ? max($min, min($max, (int) $input[$key]))
            : $d[$key];

        $accent = is_string($input['accent'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $input['accent'])
            ? strtolower($input['accent'])
            : $d['accent'];

        return [
            'variant' => $pick('variant', self::VARIANTS),
            'accent' => $accent,
            'radius' => $range('radius', 0, 22),
            'navigation' => $pick('navigation', self::NAVIGATION),
            'server_layout' => $pick('server_layout', self::SERVER_LAYOUT),
            'motion' => $pick('motion', self::MOTION),
            'banners' => filter_var($input['banners'] ?? $d['banners'], FILTER_VALIDATE_BOOLEAN),
            'banner_height' => $range('banner_height', 48, 160),
            'background' => ($input['background'] ?? null) === self::BACKGROUND_NONE ? self::BACKGROUND_NONE : self::backgroundUrl($input['background'] ?? ''),
            'dim' => $range('dim', 0, 90),
            'opacity' => $range('opacity', 35, 100),
            'blur' => $range('blur', 0, 24),
            'motif' => ($input['motif'] ?? null) === self::MOTIF_NONE || Motifs::exists($input['motif'] ?? null) ? $input['motif'] : '',
            'scene' => in_array($input['scene'] ?? null, self::sceneValues(), true) ? $input['scene'] : $d['scene'],
            'login_title' => Clean::line($input['login_title'] ?? '', self::LOGIN_TITLE_MAX),
            'login_subtitle' => Clean::line($input['login_subtitle'] ?? '', self::LOGIN_SUBTITLE_MAX),
            'login_image' => self::backgroundUrl($input['login_image'] ?? ''),
        ];
    }

    public static function backgroundFor(array $design): string
    {
        $background = $design['background'] ?? '';
        if ($background === self::BACKGROUND_NONE) {
            return '';
        }
        if ($background === '' || !is_string($background)) {
            return Motifs::variantDefault($design['variant'] ?? self::defaults()['variant']);
        }

        return self::backgroundUrl($background);
    }

    public static function backgroundUrl(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > 500) {
            return '';
        }
        if (preg_match('/["\'()\\\\<>\s]/', $value)) {
            return '';
        }
        $local = str_starts_with($value, '/') && !str_starts_with($value, '//');
        $remote = str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false;

        return ($local || $remote) ? $value : '';
    }

    public static function fromStored(?string $stored): array
    {
        $decoded = json_decode((string) $stored, true);

        return self::sanitize(is_array($decoded) ? $decoded : []);
    }

    public static function toCss(array $design): string
    {
        $design = self::sanitize($design);
        $resolved = self::backgroundFor($design);
        if (($design["background"] ?? "") === "" && self::resolveScene($design) !== "none") {
            $resolved = "";
        }
        $background = $resolved === '' ? 'none' : 'url("' . $resolved . '")';

        $vars = [
            '--techtyl-accent' => $design['accent'],
            '--techtyl-radius' => $design['radius'] . 'px',
            '--techtyl-banner-height' => $design['banner_height'] . 'px',
            '--techtyl-background' => $background,
            '--techtyl-dim' => (string) ($design['dim'] / 100),
            '--techtyl-opacity' => $design['opacity'] . '%',
            '--techtyl-blur' => $design['blur'] . 'px',
            '--techtyl-login-image' => $design['login_image'] === '' ? 'none' : 'url("' . $design['login_image'] . '")',
        ];
        if ($design['login_title'] !== '') {
            $vars['--techtyl-login-title'] = Clean::cssString($design['login_title']);
        }
        if ($design['login_subtitle'] !== '') {
            $vars['--techtyl-login-subtitle'] = Clean::cssString($design['login_subtitle']);
        }

        $css = '';
        foreach ($vars as $property => $value) {
            $css .= $property . ':' . $value . ';';
        }

        return ':root{' . $css . '}';
    }

    public static function sceneValues(): array
    {
        return array_merge(['auto', 'none'], self::SCENES);
    }

    public static function resolveScene(array $design): string
    {
        $design = self::sanitize($design);
        $scene = $design['scene'];
        if ($scene !== 'auto') {
            return $scene;
        }
        if (self::customBackground($design)) {
            return 'none';
        }

        return self::VARIANT_SCENES[$design['variant']] ?? 'contours';
    }

    private static function customBackground(array $design): bool
    {
        $background = $design["background"] ?? "";

        return is_string($background) && $background !== "" && $background !== self::BACKGROUND_NONE;
    }

    public static function attributes(array $design): array
    {
        $design = self::sanitize($design);

        return [
            'data-techtyl-variant' => $design['variant'],
            'data-techtyl-nav' => $design['navigation'],
            'data-techtyl-servers' => $design['server_layout'],
            'data-techtyl-motion' => $design['motion'],
            'data-techtyl-scene' => self::resolveScene($design),
            'data-techtyl-banners' => $design['banners'] ? 'an' : 'aus',
            'data-techtyl-logintext' => $design['login_title'] !== '' || $design['login_subtitle'] !== '' ? 'an' : 'aus',
            'data-techtyl-loginbild' => $design['login_image'] !== '' ? 'an' : 'aus',
        ];
    }
}
