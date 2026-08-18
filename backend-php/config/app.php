<?php declare(strict_types=1);
return [
    'allowed_origins' => array_values(array_filter([getenv('APP_URL') ?: null])),
    'max_json_bytes' => 1_048_576,
];
