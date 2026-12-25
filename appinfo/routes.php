<?php
return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'project#index', 'url' => '/api/v1/projects', 'verb' => 'GET'],
        ['name' => 'project#create', 'url' => '/api/v1/projects', 'verb' => 'POST'],
        ['name' => 'project#show', 'url' => '/api/v1/projects/{id}', 'verb' => 'GET'],
        ['name' => 'project#update', 'url' => '/api/v1/projects/{id}', 'verb' => 'PUT'],
        ['name' => 'project#destroy', 'url' => '/api/v1/projects/{id}', 'verb' => 'DELETE'],
        ['name' => 'period#index', 'url' => '/api/v1/projects/{projectId}/periods', 'verb' => 'GET'],
        ['name' => 'period#listAll', 'url' => '/api/v1/periods', 'verb' => 'GET'],
        ['name' => 'period#create', 'url' => '/api/v1/projects/{projectId}/periods', 'verb' => 'POST'],
        ['name' => 'period#show', 'url' => '/api/v1/periods/{id}', 'verb' => 'GET'],
        ['name' => 'period#update', 'url' => '/api/v1/periods/{id}', 'verb' => 'PUT'],
        ['name' => 'period#destroy', 'url' => '/api/v1/periods/{id}', 'verb' => 'DELETE'],
        ['name' => 'team#index', 'url' => '/api/v1/projects/{projectId}/team', 'verb' => 'GET'],
        ['name' => 'team#create', 'url' => '/api/v1/projects/{projectId}/team', 'verb' => 'POST'],
        ['name' => 'team#destroy', 'url' => '/api/v1/team/{id}', 'verb' => 'DELETE'],
        ['name' => 'user#index', 'url' => '/api/v1/users', 'verb' => 'GET'],
        ['name' => 'invoice#index', 'url' => '/api/v1/projects/{projectId}/invoices', 'verb' => 'GET'],
        ['name' => 'invoice#listAll', 'url' => '/api/v1/invoices', 'verb' => 'GET'],
        ['name' => 'invoice#create', 'url' => '/api/v1/invoices', 'verb' => 'POST'],
        ['name' => 'invoice#show', 'url' => '/api/v1/invoices/{id}', 'verb' => 'GET'],
        ['name' => 'invoice#file', 'url' => '/api/v1/invoices/{id}/file', 'verb' => 'GET'],
        ['name' => 'invoice#removeFile', 'url' => '/api/v1/invoices/{id}/file', 'verb' => 'DELETE'],
        ['name' => 'invoice#update', 'url' => '/api/v1/invoices/{id}', 'verb' => 'PUT'],
        ['name' => 'invoice#destroy', 'url' => '/api/v1/invoices/{id}', 'verb' => 'DELETE'],
        ['name' => 'invoice#ocrPreview', 'url' => '/api/v1/invoices/ocr-preview', 'verb' => 'POST'],
        ['name' => 'invoice#ocr', 'url' => '/api/v1/invoices/{id}/ocr', 'verb' => 'POST'],
        ['name' => 'settings#index', 'url' => '/api/v1/settings', 'verb' => 'GET'],
        ['name' => 'settings#groupFolders', 'url' => '/api/v1/settings/groupFolders', 'verb' => 'GET'],
        ['name' => 'settings#update', 'url' => '/api/v1/settings', 'verb' => 'PUT'],
        ['name' => 'auth#me', 'url' => '/api/v1/auth/me', 'verb' => 'GET'],
        ['name' => 'dashboard#stats', 'url' => '/api/v1/dashboard/stats', 'verb' => 'GET'],

        // Catch-all for Vue Router deep links
        ['name' => 'page#index', 'url' => '/{path}', 'verb' => 'GET', 'postfix' => 'catchall', 'requirements' => ['path' => '.+']],
    ]
];
