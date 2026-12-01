<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Overview;

final class Tile
{
    public const TONES = ['neutral', 'ok', 'warn', 'bad'];

    public function __construct(
        public readonly string $title,
        public readonly string $value,
        public readonly ?string $link = null,
        public readonly ?string $hint = null,
        public readonly string $tone = 'neutral',
        public readonly ?string $icon = null,
    ) {
    }

    public function toArray(): array
    {
        $hint = $this->hint !== null ? trim($this->hint) : '';

        return [
            'title' => mb_substr(trim($this->title), 0, 40),
            'value' => mb_substr(trim($this->value), 0, 24),
            'link' => self::safeLink($this->link),
            'hint' => $hint === '' ? null : mb_substr($hint, 0, 60),
            'tone' => in_array($this->tone, self::TONES, true) ? $this->tone : 'neutral',
            'icon' => is_string($this->icon) && preg_match('/^[a-z0-9-]{1,32}$/', $this->icon) === 1 ? $this->icon : 'puzzle-piece',
        ];
    }

    private static function safeLink(?string $link): ?string
    {
        if ($link === null || $link === '' || strlen($link) > 300) {
            return null;
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//') && !str_contains($link, '\\')) {
            return $link;
        }
        $parts = parse_url($link);
        $panel = parse_url((string) config('app.url'));
        if (!is_array($parts) || !is_array($panel)) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $sameHost = isset($parts['host'], $panel['host']) && strcasecmp($parts['host'], $panel['host']) === 0;
        if (!in_array($scheme, ['http', 'https'], true) || !$sameHost) {
            return null;
        }
        $path = $parts['path'] ?? '/';

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
