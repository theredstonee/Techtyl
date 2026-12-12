<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Tools;

use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\RequestException;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class Wings
{
    public const MAX_PULLS = 3;

    private array $listed = [];

    public function __construct(private Server $server)
    {
    }

    public static function for(Server $server): self
    {
        return new self($server);
    }

    public static function path(string $path): string
    {
        if (strlen($path) > 1024 || preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
            throw ToolsException::invalid('path_invalid');
        }
        $clean = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw ToolsException::invalid('path_invalid');
            }
            $clean[] = $segment;
        }

        return '/' . implode('/', $clean);
    }

    public static function filename(string $name): string
    {
        if ($name === '' || strlen($name) > 191 || $name === '.' || $name === '..'
            || preg_match('/[\x00-\x1f\x7f\\\\\/]/', $name)) {
            throw ToolsException::invalid('filename_invalid');
        }

        return $name;
    }

    public function list(string $directory): array
    {
        $directory = self::path($directory);
        try {
            $entries = $this->listed[$directory] ??= $this->files()->getDirectory($directory);
        } catch (DaemonConnectionException $e) {
            if ($directory !== '/' && in_array($e->getStatusCode(), [404, 500], true)) {
                $cut = strrpos($directory, '/');
                $name = substr($directory, $cut + 1);
                $exists = false;
                foreach ($this->list($cut === 0 ? '/' : substr($directory, 0, $cut)) as $entry) {
                    if ($entry['name'] === $name && !$entry['file']) {
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    return [];
                }
            }
            throw $this->failed('Verzeichnis lesen', $e);
        }

        $list = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (!is_array($entry) || !is_string($entry['name'] ?? null)) {
                continue;
            }
            $list[] = [
                'name' => $entry['name'],
                'size' => (int) ($entry['size'] ?? 0),
                'file' => (bool) ($entry['file'] ?? false),
                'modified' => (string) ($entry['modified'] ?? ''),
            ];
        }

        return $list;
    }

    public function stat(string $directory, string $name): ?array
    {
        $name = self::filename($name);
        foreach ($this->list($directory) as $entry) {
            if ($entry['name'] === $name) {
                return $entry;
            }
        }

        return null;
    }

    public function ensureDirectory(string $directory): void
    {
        $this->listed = [];
        $directory = self::path($directory);
        if ($directory === '/') {
            return;
        }
        $cut = strrpos($directory, '/');
        $parent = $cut === 0 ? '/' : substr($directory, 0, $cut);
        $name = substr($directory, $cut + 1);
        foreach ($this->list($parent) as $entry) {
            if ($entry['name'] === $name) {
                if ($entry['file']) {
                    throw ToolsException::conflict('not_a_folder', ['name' => $name]);
                }

                return;
            }
        }
        try {
            $this->files()->createDirectory($name, $parent);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Ordner anlegen', $e);
        }
    }

    public function pull(string $url, string $directory, string $filename): string
    {
        $this->listed = [];
        $url = ExternalHttp::downloadUrl($url);
        $directory = self::path($directory);
        $filename = self::filename($filename);
        try {
            $response = $this->files()->pull($url, $directory, ['filename' => $filename, 'use_header' => false, 'foreground' => false]);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Download starten', $e);
        }
        $data = json_decode((string) $response->getBody(), true);
        $identifier = is_array($data) ? ($data['identifier'] ?? null) : null;
        if (!is_string($identifier) || $identifier === '') {
            Log::warning('techtyl tools: Wings lieferte keine Download-Kennung', ['server' => $this->server->uuid]);
            throw ToolsException::daemon();
        }

        return $identifier;
    }

    public function downloads(): array
    {
        $data = $this->request('GET', '/files/pull', [], 'Downloads lesen');
        $list = [];
        foreach (is_array($data['downloads'] ?? null) ? $data['downloads'] : [] as $download) {
            $id = $download['Identifier'] ?? $download['identifier'] ?? null;
            if (is_string($id)) {
                $progress = (float) ($download['Progress'] ?? $download['progress'] ?? 0);
                $list[$id] = (int) max(0, min(100, round($progress * 100)));
            }
        }

        return $list;
    }

    public function cancelDownload(string $identifier): void
    {
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $identifier)) {
            return;
        }
        try {
            $this->request('DELETE', '/files/pull/' . $identifier, [], 'Download abbrechen');
        } catch (\Throwable $e) {
        }
    }

    public function delete(string $directory, array $names): void
    {
        $this->listed = [];
        $directory = self::path($directory);
        $names = array_map([self::class, 'filename'], array_values($names));
        if ($names === []) {
            return;
        }
        try {
            $this->files()->deleteFiles($directory, $names);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Datei löschen', $e);
        }
    }

    // Benennt eine Datei innerhalb eines Verzeichnisses um (Ziel darf noch nicht existieren)
    public function rename(string $directory, string $from, string $to): void
    {
        $this->listed = [];
        $directory = self::path($directory);
        try {
            $this->files()->renameFiles($directory, [['from' => self::filename($from), 'to' => self::filename($to)]]);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Datei umbenennen', $e);
        }
    }

    public function put(string $path, string $content): void
    {
        $this->listed = [];
        try {
            $this->files()->putContent(self::path($path), $content);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Datei schreiben', $e);
        }
    }

    public function read(string $path, int $maxBytes = 262144): ?string
    {
        try {
            return $this->files()->getContent(self::path($path), $maxBytes);
        } catch (DaemonConnectionException $e) {
            if (in_array($e->getStatusCode(), [400, 404], true)) {
                return null;
            }
            throw $this->failed('Datei lesen', $e);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function hash(string $path, string $algorithm, int $maxBytes = 268435456): ?string
    {
        if (!in_array($algorithm, ['sha1', 'sha256', 'md5'], true)) {
            throw new \InvalidArgumentException('Unbekanntes Hash-Verfahren.');
        }
        try {
            $response = $this->files()->getHttpClient()->get(
                sprintf('/api/servers/%s/files/contents', $this->server->uuid),
                ['query' => ['file' => self::path($path)], 'stream' => true, 'timeout' => 120, 'read_timeout' => 30]
            );
            $context = hash_init($algorithm);
            $stream = $response->getBody();
            $total = 0;
            while (!$stream->eof()) {
                $chunk = $stream->read(1048576);
                $total += strlen($chunk);
                if ($total > $maxBytes) {
                    $stream->close();

                    return null;
                }
                hash_update($context, $chunk);
            }

            return hash_final($context);
        } catch (BadResponseException $e) {
            if ($e->getResponse()->getStatusCode() === 404) {
                return null;
            }
            throw $this->failed('Prüfsumme bilden', $e);
        } catch (GuzzleException $e) {
            throw $this->failed('Prüfsumme bilden', $e);
        }
    }

    public function tail(string $path, int $keepBytes, int $maxRead = 33554432): array
    {
        $keepBytes = max(1024, $keepBytes);
        $maxRead = max($keepBytes, $maxRead);
        $path = self::path($path);
        $empty = ['text' => null, 'missing' => true, 'too_large' => false, 'truncated' => false, 'bytes' => 0];
        $slash = strrpos($path, '/');
        if ($slash === false || $slash === 0) {
            $directory = '/';
            $file = $slash === false ? $path : substr($path, 1);
        } else {
            $directory = substr($path, 0, $slash);
            $file = substr($path, $slash + 1);
        }
        $stat = $this->stat($directory, $file);
        if ($stat === null || !$stat['file']) {
            return $empty;
        }
        $size = $stat['size'];
        if ($size > $maxRead) {
            return ['text' => null, 'missing' => false, 'too_large' => true, 'truncated' => false, 'bytes' => $size];
        }
        if ($size <= $keepBytes) {
            $text = $this->read($path, $keepBytes);

            return $text === null
                ? $empty
                : ['text' => self::utf8($text), 'missing' => false, 'too_large' => false, 'truncated' => false, 'bytes' => $size];
        }

        $cacheKey = 'techtyl:tail:' . sha1($this->server->uuid . $path . $keepBytes) . ':' . $size . ':' . $stat['modified'];
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = $this->files()->getHttpClient()->get(
                sprintf('/api/servers/%s/files/contents', $this->server->uuid),
                ['query' => ['file' => $path], 'stream' => true, 'timeout' => 30, 'read_timeout' => 10]
            );
        } catch (BadResponseException $e) {
            if ($e->getResponse()->getStatusCode() === 404) {
                return $empty;
            }
            throw $this->failed('Datei lesen', $e);
        } catch (GuzzleException $e) {
            throw $this->failed('Datei lesen', $e);
        }

        $stream = $response->getBody();
        $buffer = '';
        $total = 0;
        while (!$stream->eof()) {
            $chunk = $stream->read(65536);
            $total += strlen($chunk);
            if ($total > $maxRead) {
                $stream->close();

                return ['text' => null, 'missing' => false, 'too_large' => true, 'truncated' => false, 'bytes' => $size];
            }
            $buffer .= $chunk;
            if (strlen($buffer) > $keepBytes) {
                $buffer = substr($buffer, -$keepBytes);
            }
        }
        $break = strpos($buffer, "\n");
        if ($break !== false) {
            $buffer = substr($buffer, $break + 1);
        }

        $result = ['text' => self::utf8($buffer), 'missing' => false, 'too_large' => false, 'truncated' => true, 'bytes' => $size];
        Cache::put($cacheKey, $result, 60);

        return $result;
    }

    public function command(string $command): void
    {
        if ($command === '' || strlen($command) > 200 || preg_match('/[\x00-\x1f\x7f]/', $command)) {
            throw ToolsException::invalid('command_rejected');
        }
        try {
            app(DaemonCommandRepository::class)->setServer($this->server)->send($command);
        } catch (DaemonConnectionException $e) {
            if ($e->getStatusCode() === 502) {
                throw ToolsException::conflict('console_unavailable');
            }
            throw $this->failed('Befehl senden', $e);
        }
    }

    public function compress(string $directory, array $names): array
    {
        $this->listed = [];
        $directory = self::path($directory);
        $names = array_map([self::class, 'filename'], array_values($names));
        if ($names === []) {
            throw ToolsException::invalid('world_unknown');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(150);
        }
        try {
            $response = $this->files()->getHttpClient()->post(
                sprintf('/api/servers/%s/files/compress', $this->server->uuid),
                [
                    'json' => ['root' => $directory, 'files' => $names],
                    'timeout' => 120,
                    'read_timeout' => 120,
                    'http_errors' => true,
                ]
            );
        } catch (RequestException $e) {
            $status = $e->getResponse() !== null ? $e->getResponse()->getStatusCode() : 0;
            if ($status === 409) {
                throw ToolsException::conflict('world_disk');
            }
            Log::warning('techtyl tools: Archiv fehlgeschlagen', [
                'server' => $this->server->uuid,
                'status' => $status,
                'error' => substr($e->getMessage(), 0, 300),
            ]);
            throw $status === 0 ? ToolsException::conflict('world_archive_slow') : ToolsException::daemon();
        } catch (GuzzleException $e) {
            Log::warning('techtyl tools: Archiv ohne Antwort', [
                'server' => $this->server->uuid,
                'error' => substr($e->getMessage(), 0, 300),
            ]);
            throw ToolsException::conflict('world_archive_slow');
        }

        $data = json_decode((string) $response->getBody(), true);
        $archive = is_array($data) ? ($data['name'] ?? null) : null;
        if (!is_string($archive) || !preg_match('/^archive-\d{4}-\d{2}-\d{2}T\d{6}(?:Z|[+-]\d{4})(?:-\d{1,3})?\.tar\.gz$/', $archive)) {
            Log::warning('techtyl tools: Archivname unerwartet', ['server' => $this->server->uuid]);
            throw ToolsException::daemon();
        }

        return ['name' => $archive, 'size' => max(0, (int) ($data['size'] ?? 0))];
    }

    public function state(): string
    {
        try {
            $details = app(DaemonServerRepository::class)->setServer($this->server)->getDetails();
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Zustand lesen', $e);
        }

        return is_string($details['state'] ?? null) ? $details['state'] : 'offline';
    }

    public function power(string $action): void
    {
        if (!in_array($action, ['start', 'stop', 'restart', 'kill'], true)) {
            throw new \InvalidArgumentException('Unbekannte Aktion.');
        }
        try {
            app(DaemonPowerRepository::class)->setServer($this->server)->send($action);
        } catch (DaemonConnectionException $e) {
            throw $this->failed('Server schalten', $e);
        }
    }

    private static function utf8(string $text): string
    {
        $clean = mb_scrub($text, 'UTF-8');

        return str_replace("\0", '', $clean);
    }

    private ?DaemonFileRepository $repository = null;

    private function files(): DaemonFileRepository
    {
        return $this->repository ??= app(DaemonFileRepository::class)->setServer($this->server);
    }

    private function request(string $method, string $path, array $options, string $what): array
    {
        try {
            $response = $this->files()->getHttpClient()->request($method, sprintf('/api/servers/%s', $this->server->uuid) . $path, $options);
        } catch (GuzzleException $e) {
            throw $this->failed($what, $e);
        }
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) ? $data : [];
    }

    private function failed(string $what, \Throwable $e): ToolsException
    {
        Log::warning('techtyl tools: Wings-Aufruf fehlgeschlagen (' . $what . ')', [
            'server' => $this->server->uuid,
            'error' => substr($e->getMessage(), 0, 500),
        ]);

        return ToolsException::daemon();
    }
}
