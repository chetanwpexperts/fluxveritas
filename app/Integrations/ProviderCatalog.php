<?php

namespace App\Integrations;

final class ProviderCatalog
{
    public const AI = [
        'openai' => ['label' => 'OpenAI / ChatGPT API', 'url' => 'https://api.openai.com/v1/chat/completions', 'format' => 'openai'],
        'anthropic' => ['label' => 'Anthropic / Claude API', 'url' => 'https://api.anthropic.com/v1/messages', 'format' => 'anthropic'],
        'gemini' => ['label' => 'Google Gemini API', 'url' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions', 'format' => 'openai'],
        'mistral' => ['label' => 'Mistral API', 'url' => 'https://api.mistral.ai/v1/chat/completions', 'format' => 'openai'],
        'groq' => ['label' => 'Groq API', 'url' => 'https://api.groq.com/openai/v1/chat/completions', 'format' => 'openai'],
    ];
}
