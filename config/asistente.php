<?php

return [
    'proveedor' => env('ACADEMIC_AI_PROVIDER', 'ollama'),
    'modelo_gateway' => env('ACADEMIC_AI_MODEL'),
    'token_gateway' => env('VERCEL_OIDC_TOKEN'),
    'url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
    'modelo' => env('OLLAMA_MODEL', 'qwen2.5:1.5b'),
    'espera_segundos' => 90,
    'capas_gpu' => (int) env('OLLAMA_GPU_LAYERS', 0),
];
