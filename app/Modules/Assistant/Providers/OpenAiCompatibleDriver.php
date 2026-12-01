<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Assistant\Providers;

class OpenAiCompatibleDriver implements Driver
{
    public function __construct(
        protected Transport $transport,
        protected string $url,
        protected array $headers,
        protected string $model,
        protected string $tokenParam = 'max_tokens',
        protected bool $usage = false,
    ) {
    }

    public function chat(string $system, array $messages, int $maxTokens, callable $onText, callable $onIdle): Result
    {
        $body = [
            'model' => $this->model,
            'messages' => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'stream' => true,
            $this->tokenParam => $maxTokens,
        ];
        if ($this->usage) {
            $body['stream_options'] = ['include_usage' => true];
        }

        $result = new Result();
        try {
            $complete = $this->transport->stream($this->url, $this->headers, $body, function (string $event, array $data) use ($result, $onText): bool {
                if (isset($data['error'])) {
                    $code = is_array($data['error']) ? ($data['error']['code'] ?? 0) : 0;
                    $detail = Transport::errorDetail((string) json_encode($data));
                    throw is_int($code) && $code >= 400
                        ? ProviderException::fromStatus($code, $detail)
                        : new ProviderException(ProviderException::UNAVAILABLE, $detail);
                }
                if (is_array($data['usage'] ?? null)) {
                    $result->tokensIn = is_int($data['usage']['prompt_tokens'] ?? null) ? $data['usage']['prompt_tokens'] : $result->tokensIn;
                    $result->tokensOut = is_int($data['usage']['completion_tokens'] ?? null) ? $data['usage']['completion_tokens'] : $result->tokensOut;
                }
                $choice = $data['choices'][0] ?? null;
                if (!is_array($choice)) {
                    return true;
                }
                $finish = $choice['finish_reason'] ?? null;
                if ($finish === 'length') {
                    $result->stop = Result::LENGTH;
                } elseif ($finish === 'content_filter') {
                    $result->stop = Result::REFUSAL;
                }
                $text = self::text($choice['delta']['content'] ?? ($choice['message']['content'] ?? null));
                if ($text !== '') {
                    $result->text .= $text;

                    return $onText($text);
                }

                return true;
            }, $onIdle);
        } catch (ProviderException $e) {
            if ($e->kind === ProviderException::BAD_REQUEST && str_contains($e->getMessage(), 'content_filter')) {
                throw new ProviderException(ProviderException::BLOCKED, $e->getMessage(), $e->status);
            }
            throw $e;
        }

        if (!$complete) {
            $result->stop = Result::ABORTED;
        }

        return $result;
    }

    private static function text(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }
        $text = '';
        foreach (is_array($content) ? $content : [] as $part) {
            if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        return $text;
    }
}
