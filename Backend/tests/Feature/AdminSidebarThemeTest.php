<?php

use App\Models\User;

it('serves the navy-to-ocean sidebar theme on the admin panel without changing the login page theme', function () {
    $org = seedOrg();

    $dashboard = $this->actingAs($org['admin'])->get('/admin')->assertOk()->getContent();
    expect($dashboard)
        ->toContain('--ft-sidebar-top: #142D52')
        ->toContain('--ft-sidebar-middle: #142D52')
        ->toContain('--ft-sidebar-bottom: #142D52')
        ->toContain('--ft-sidebar-indicator: #38DFCB')
        ->toContain('fi-sidebar-item-badge-ctn')
        ->toContain('sn-sidebar-brand')
        ->toContain('SkillNexus ERP')
        ->toContain('Everything in One Ecosystem')
        ->toContain('skillnexus-icon.png')
        ->toContain('font-size: 18px')
        ->toContain('font-size: 11px')
        ->toContain('#B9D4F5')
        ->not->toContain('sn-sidebar-logo')
        ->not->toContain('/brand/skillnexus-logo-sidebar.png')
        ->not->toContain('skillnexus-mark-sidebar.png')
        ->toContain('background: transparent !important;')
        ->not->toContain('box-shadow: 0 6px 16px rgba(6, 20, 48, 0.22);')
        ->not->toContain('filter: drop-shadow(0 1px 1px rgba(6, 20, 48, 0.18));')
        ->not->toContain('linear-gradient(180deg, var(--ft-navy) 0%, var(--ft-navy-2) 42%');

    auth()->logout();
    $this->flushSession();
    $login = $this->get('/admin/login')->assertOk()->getContent();
    expect($login)
        ->toContain('--ft-login-navy: #0B2D6B')
        ->toContain('ft-login-brand')
        ->toContain('/brand/skillnexus-icon.png')
        ->toContain('Everything in One Ecosystem');
});

it('keeps the same sidebar navigation for each web login role after the redesign', function (string $roleKey) {
    $org = seedOrg();
    $coordinator = User::query()->where('role', 'center_coordinator')->first();
    $user = match ($roleKey) {
        'admin' => $org['admin'],
        'director' => $org['director'],
        'center_manager' => $org['centerManager'],
        default => $coordinator,
    };

    if ($user === null) {
        $user = User::create([
            'name' => 'Coordinator Theme',
            'email' => 'coord-theme@test.local',
            'login_id' => 'coordtheme',
            'password' => bcrypt('Coord@123'),
            'role' => 'center_coordinator',
            'is_active' => true,
        ]);
        $user->coordinatedCenters()->attach($org['centerA']->id);
    }

    $html = $this->actingAs($user)->get('/admin')->assertOk()->getContent();
    expect($html)
        ->toContain('fi-sidebar-nav')
        ->toContain('--ft-sidebar-gradient')
        ->toContain('sn-sidebar-brand')
        ->toContain('SkillNexus ERP')
        ->toContain('Everything in One Ecosystem')
        ->toContain('ftSidebarCollapsedGroups')
        ->toContain('toggleCollapsedGroup')
        ->not->toContain('syncSidebarAccordion');
})->with(['admin', 'director', 'center_manager', 'center_coordinator']);

it('serves independent multi-expand sidebar group behavior without the single-expand accordion', function () {
    $org = seedOrg();

    $html = $this->actingAs($org['admin'])->get('/admin')->assertOk()->getContent();

    expect($html)
        ->toContain('ftSidebarCollapsedGroups')
        ->toContain('sessionStorage')
        ->toContain('restoreSidebarGroups')
        ->toContain('defaultCollapsedGroups')
        ->toContain('isSidebarFullRefresh')
        ->not->toContain('syncSidebarAccordion')
        ->not->toContain('installSidebarAccordion')
        ->toContain('Finance Management')
        ->toContain('HR &amp; Payroll Management');
});
