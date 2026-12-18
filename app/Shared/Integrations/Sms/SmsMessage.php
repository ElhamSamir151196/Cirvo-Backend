<?php

namespace App\Shared\Integrations\Sms;

/**
 * Provider-agnostic SMS payload.
 *
 * `to` is always E.164 (e.g. +201001234567); each driver adapts it to its provider's format.
 */
final readonly class SmsMessage
{
    public function __construct(
        public string $to,
        public string $text,
    ) {}

    /** True when the text contains non-ASCII characters (e.g. Arabic) and needs unicode encoding. */
    public function isUnicode(): bool
    {
        return preg_match('/[^\x00-\x7F]/', $this->text) === 1;
    }

    /** Number without the leading "+" (format most providers expect). */
    public function toDigits(): string
    {
        return ltrim($this->to, '+');
    }
}
