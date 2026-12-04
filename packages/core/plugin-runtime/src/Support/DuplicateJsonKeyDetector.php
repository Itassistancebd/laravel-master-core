<?php

namespace MasterCore\PluginRuntime\Support;

/** Detects duplicate object keys after JSON syntax has been checked by json_decode(). */
final class DuplicateJsonKeyDetector
{
    private int $offset = 0;

    private function __construct(private readonly string $json) {}

    public static function containsDuplicateKeys(string $json): bool
    {
        $detector = new self($json);

        try {
            $detector->skipWhitespace();
            $detector->parseValue();
            $detector->skipWhitespace();

            return $detector->offset !== strlen($json);
        } catch (\Throwable) {
            // The caller has already checked JSON syntax. Any disagreement fails closed.
            return true;
        }
    }

    private function parseValue(): void
    {
        $this->skipWhitespace();
        $next = $this->json[$this->offset] ?? '';

        if ($next === '{') {
            $this->parseObject();
            return;
        }
        if ($next === '[') {
            $this->parseArray();
            return;
        }
        if ($next === '"') {
            $this->parseString();
            return;
        }

        while ($this->offset < strlen($this->json) && ! str_contains(",]} \t\r\n", $this->json[$this->offset])) {
            $this->offset++;
        }
    }

    private function parseObject(): void
    {
        $this->offset++;
        $this->skipWhitespace();
        if (($this->json[$this->offset] ?? '') === '}') {
            $this->offset++;
            return;
        }

        $keys = [];
        while (true) {
            $this->skipWhitespace();
            $rawKey = $this->parseString();
            $key = json_decode($rawKey, true, 2, JSON_THROW_ON_ERROR);
            $keyIndex = 'key:'.base64_encode($key);
            if (isset($keys[$keyIndex])) {
                throw new \UnexpectedValueException('Duplicate JSON object key.');
            }
            $keys[$keyIndex] = true;

            $this->skipWhitespace();
            $this->expect(':');
            $this->parseValue();
            $this->skipWhitespace();
            if (($this->json[$this->offset] ?? '') === '}') {
                $this->offset++;
                return;
            }
            $this->expect(',');
        }
    }

    private function parseArray(): void
    {
        $this->offset++;
        $this->skipWhitespace();
        if (($this->json[$this->offset] ?? '') === ']') {
            $this->offset++;
            return;
        }

        while (true) {
            $this->parseValue();
            $this->skipWhitespace();
            if (($this->json[$this->offset] ?? '') === ']') {
                $this->offset++;
                return;
            }
            $this->expect(',');
        }
    }

    private function parseString(): string
    {
        $start = $this->offset;
        $this->expect('"');
        while ($this->offset < strlen($this->json)) {
            $character = $this->json[$this->offset++];
            if ($character === '\\') {
                $this->offset++;
                continue;
            }
            if ($character === '"') {
                return substr($this->json, $start, $this->offset - $start);
            }
        }

        throw new \UnexpectedValueException('Unterminated JSON string.');
    }

    private function expect(string $character): void
    {
        if (($this->json[$this->offset] ?? '') !== $character) {
            throw new \UnexpectedValueException('Unexpected JSON token.');
        }
        $this->offset++;
    }

    private function skipWhitespace(): void
    {
        $length = strlen($this->json);
        while ($this->offset < $length && str_contains(" \t\r\n", $this->json[$this->offset])) {
            $this->offset++;
        }
    }
}
