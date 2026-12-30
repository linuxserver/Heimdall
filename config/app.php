<?php

use App\Helpers\AppSource;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Facade;

return [

    'version' => '2.8.10',

    'appsource' => env('APP_SOURCE', AppSource::DEFAULT),

    'allow_internal_requests' => env('ALLOW_INTERNAL_REQUESTS', false),

    'block_internal_app_requests' => (bool) env('BLOCK_INTERNAL_APP_REQUESTS', false),

    'aliases' => Facade::defaultAliases()->merge([
        'EnhancedApps' => App\EnhancedApps::class,
        'Form' => App\Facades\Form::class,
        'Redis' => Illuminate\Support\Facades\Redis::class,
        'SupportedApps' => App\SupportedApps::class,
        'Yaml' => Symfony\Component\Yaml\Yaml::class,
    ])->toArray(),

    'auth_roles_enable' =>  (bool) env('AUTH_ROLES_ENABLE', false),

    'auth_roles_header' =>  env('AUTH_ROLES_HEADER', 'remote-groups'),

    'auth_roles_admin' =>  env('AUTH_ROLES_ADMIN', 'admin'),

    'auth_roles_delimiter' =>  env('AUTH_ROLES_DELIMITER', ','),

];
