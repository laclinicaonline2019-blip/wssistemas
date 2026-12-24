<?php

/* Marketing com agentes de IA (Fase 21). */
return [
    // Chamadas à IA por empresa/dia (cada agente = 1; cada narração de cena = 1).
    'daily_ai_calls' => (int) env('MARKETING_DAILY_AI_CALLS', 60),
    'web_searches' => (int) env('MARKETING_WEB_SEARCHES', 6),
    'tts_model' => env('MARKETING_TTS_MODEL', 'gpt-4o-mini-tts'),
    'tts_voice' => env('MARKETING_TTS_VOICE', 'nova'),
];
