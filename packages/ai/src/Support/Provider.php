<?php

namespace Modules\Ai\Support;

/** I modi di collegare un modello. Il nome del modello resta libero. */
enum Provider: string
{
    case Ollama = 'ollama';
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case OpenAiCompatible = 'openai-compatible';

    public function label(): string
    {
        return match ($this) {
            self::Ollama => 'Modello locale (Ollama)',
            self::OpenAi => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Gemini => 'Google Gemini',
            self::OpenAiCompatible => 'Altro servizio compatibile con OpenAI',
        };
    }

    /**
     * Indirizzo dei servizi noti. Non è modificabile: così la chiave salvata
     * non può essere spedita altrove.
     */
    public function fixedUrl(): ?string
    {
        return match ($this) {
            self::OpenAi => 'https://api.openai.com/v1',
            self::Anthropic => 'https://api.anthropic.com/v1',
            self::Gemini => 'https://generativelanguage.googleapis.com/v1beta',
            self::Ollama, self::OpenAiCompatible => null,
        };
    }

    public function needsKey(): bool
    {
        return $this->fixedUrl() !== null;
    }
}
