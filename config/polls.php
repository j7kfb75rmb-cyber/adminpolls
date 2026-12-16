<?php

return [
    // Вариант 2
    'display_timezone' => 'Europe/Moscow',
    'suspicious_seconds_per_question' => 3,

    // Без 0, O, o, 1, l, I (56 символов)
    'link_code_alphabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789',
    'link_code_length' => 7,
    'link_code_max_attempts' => 5,
];
