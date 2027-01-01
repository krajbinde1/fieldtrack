<?php

it('serves the transparent sidebar logo through laravel with an image content type', function () {
    $response = $this->get('/brand/skillnexus-logo-sidebar.png');

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    expect(substr($response->getContent() ?: file_get_contents($response->getFile()->getPathname()), 0, 8))
        ->toBe("\x89PNG\r\n\x1a\n");
});

it('serves the transparent sidebar mark through laravel with an image content type', function () {
    $response = $this->get('/brand/skillnexus-mark-sidebar.png');

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    expect(is_file(resource_path('brand/skillnexus-mark-sidebar.png')))->toBeTrue()
        ->and(is_file(public_path('brand/skillnexus-mark-sidebar.png')))->toBeTrue();
});

it('keeps the sidebar logo files tracked for deployment', function () {
    expect(is_file(public_path('brand/skillnexus-logo.png')))->toBeTrue()
        ->and(is_file(public_path('brand/skillnexus-icon.png')))->toBeTrue()
        ->and(is_file(public_path('brand/favicon.ico')))->toBeTrue()
        ->and(is_file(public_path('brand/skillnexus-logo-sidebar.png')))->toBeTrue()
        ->and(is_file(resource_path('brand/skillnexus-logo-sidebar.png')))->toBeTrue();

    $htaccess = file_get_contents(public_path('.htaccess'));
    expect($htaccess)
        ->toContain('RewriteRule ^brand/skillnexus-logo-sidebar\.png$ index.php [L]')
        ->toContain('RewriteRule ^brand/skillnexus-mark-sidebar\.png$ index.php [L]');
});
