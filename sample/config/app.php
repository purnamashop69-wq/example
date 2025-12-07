<?php
/**
 * Application Configuration
 */

return [
    // Application Info
    'name' => env('APP_NAME', 'Personal Diary'),
    'env' => env('APP_ENV', 'production'),
    'debug' => env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'timezone' => env('APP_TIMEZONE', 'UTC'),
    'locale' => env('APP_LOCALE', 'en'),
    'version' => env('APP_VERSION', '2.0.0'),
    
    // Encryption
    'key' => env('APP_KEY'),
    'cipher' => 'AES-256-CBC',
    
    // Maintenance
    'maintenance' => [
        'enabled' => env('MAINTENANCE_MODE', false),
        'allowed_ips' => ['127.0.0.1'],
    ],
    
    // Providers
    'providers' => [
        App\Providers\AppServiceProvider::class,
        App\Providers\AuthServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
    ],
    
    // Features
    'features' => [
        'registration' => env('ENABLE_REGISTRATION', true),
        'email_verification' => env('ENABLE_EMAIL_VERIFICATION', false),
        'two_factor_auth' => env('ENABLE_TWO_FACTOR_AUTH', false),
        'backup' => env('ENABLE_BACKUP_AUTOMATIC', true),
        'api' => env('ENABLE_API', true),
        'voice_notes' => true,
        'export_pdf' => true,
        'cloud_sync' => false,
    ],
    
    // Limits
    'limits' => [
        'daily_entries' => 50,
        'images_per_entry' => 20,
        'tags_per_entry' => 10,
        'storage_per_user' => 1073741824, // 1GB
        'api_requests_per_minute' => 60,
    ],
];