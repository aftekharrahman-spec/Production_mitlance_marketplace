<?php

use Illuminate\Support\Facades\File;

test('application HTML shell includes viewport-fit=cover and mobile web-app meta tags', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('width=device-width, initial-scale=1, viewport-fit=cover', false)
        ->assertSee('name="mobile-web-app-capable" content="yes"', false)
        ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false);
});

test('global stylesheet defines safe-area utilities, touch scroll helpers, and mobile auto-zoom prevention', function () {
    $css = File::get(resource_path('css/app.css'));

    expect($css)
        ->toContain('overflow-x: clip;')
        ->toContain('.pb-safe')
        ->toContain('env(safe-area-inset-bottom')
        ->toContain('.touch-scroll-x')
        ->toContain('.no-scrollbar')
        ->toContain('font-size: max(16px, 1rem);')
        ->toContain('.prose table');
});

test('mobile bottom navigation bar is integrated across public and sidebar layouts with role-aware tabs', function () {
    $mobileNavPath = resource_path('js/components/mobile-bottom-nav.tsx');
    expect(File::exists($mobileNavPath))->toBeTrue();

    $mobileNav = File::get($mobileNavPath);
    expect($mobileNav)
        ->toContain('Mobile Primary Navigation')
        ->toContain('pb-safe')
        ->toContain('md:hidden')
        ->toContain('/seller/analytics')
        ->toContain('/inbox');

    $publicLayout = File::get(resource_path('js/layouts/public-layout.tsx'));
    $sidebarLayout = File::get(resource_path('js/layouts/app/app-sidebar-layout.tsx'));

    expect($publicLayout)->toContain('<MobileBottomNav />')
        ->and($sidebarLayout)->toContain('<MobileBottomNav />');
});

test('split-pane inbox, support live chat, and gig detail pages include mobile master-detail and sticky checkout adaptations', function () {
    $inbox = File::get(resource_path('js/pages/inbox/index.tsx'));
    $supportChat = File::get(resource_path('js/pages/support/chat.tsx'));
    $gigShow = File::get(resource_path('js/pages/gigs/show.tsx'));

    expect($inbox)
        ->toContain('mobileShowThreads')
        ->toContain('Back to conversations');

    expect($supportChat)
        ->toContain('mobileShowQueue')
        ->toContain('Queue (');

    expect($gigShow)
        ->toContain('gig-packages-card')
        ->toContain('Sticky Mobile & Tablet Checkout Bar');
});
