<?php

return [
    'driver' => env('ACADEMIC_STORAGE_DRIVER', 'local'),
    'node' => env('NODE_BINARY', 'node'),
    'blob_token' => env('BLOB_READ_WRITE_TOKEN'),
];
