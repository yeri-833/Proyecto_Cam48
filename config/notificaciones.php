<?php

return [
    'enviar_real' => (bool) env('NOTIFICACIONES_ENVIAR_REAL', false),
    'telegram' => [
        'base_url' => (string) env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
        'bot_token' => (string) env('TELEGRAM_BOT_TOKEN', ''),
    ],
    'whatsapp' => [
        'base_url' => (string) env('WHATSAPP_API_BASE_URL', 'https://graph.facebook.com/v20.0'),
        'phone_number_id' => (string) env('WHATSAPP_PHONE_NUMBER_ID', ''),
        'access_token' => (string) env('WHATSAPP_ACCESS_TOKEN', ''),
    ],
];
