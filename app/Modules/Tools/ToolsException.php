<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Tools;

use Pterodactyl\BlueprintFramework\Extensions\{identifier}\I18n;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Internal details belong in the log, never in the message
class ToolsException extends HttpException
{
    public ?string $key = null;

    public array $params = [];

    public static function invalid(string $key, array $params = []): self
    {
        return self::make(422, $key, $params);
    }

    public static function notFound(string $key = 'not_found', array $params = []): self
    {
        return self::make(404, $key, $params);
    }

    public static function conflict(string $key, array $params = []): self
    {
        return self::make(409, $key, $params);
    }

    public static function forbidden(string $key, array $params = []): self
    {
        return self::make(403, $key, $params);
    }

    public static function upstream(string $service): self
    {
        return self::make(502, 'upstream', ['service' => $service]);
    }

    public static function busy(string $service, int $seconds): self
    {
        $seconds = max(1, min(600, $seconds));

        return self::make(429, 'busy', ['service' => $service, 'seconds' => $seconds], ['Retry-After' => (string) $seconds]);
    }

    public static function daemon(): self
    {
        return self::make(502, 'daemon', []);
    }

    public static function limited(string $key, int $seconds): self
    {
        $seconds = max(1, min(3600, $seconds));

        return self::make(429, $key, ['seconds' => $seconds], ['Retry-After' => (string) $seconds]);
    }

    public static function failed(): self
    {
        return self::make(500, 'failed', []);
    }

    private static function make(int $status, string $key, array $params, array $headers = []): self
    {
        $exception = new self($status, I18n::t('tools.' . $key, $params), null, $headers);
        $exception->key = $key;
        $exception->params = $params;

        return $exception;
    }
}
