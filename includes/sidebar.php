<?php
$navigation = [
    'active' => ['Active Requests', '/aktif.php', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/></svg>'],
    'reports' => ['Reports', '/reports.php', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V11M10 20V5M16 20v-7M22 20H2"/></svg>'],
];
?>
<a class="skip-link" href="#main-content">Skip to content</a>
<aside class="sidebar">
    <div class="sidebar-head">
        <a class="brand sidebar-brand" href="<?= APP_BASE ?>/aktif.php" title="USM e-Service home">
            <span class="brand-mark amdi-sidebar-logo"><img src="<?= APP_BASE ?>/usm-logo.png" alt="Universiti Sains Malaysia"></span>
            <span class="sidebar-brand-copy"><strong>Digital e-Service@PKTAAB</strong><span>IT Service Management</span></span>
        </a>
        <button class="menu-toggle outline" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar-menu" title="Open navigation">
            <svg class="sidebar-mobile-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path class="mobile-menu-lines" d="M4 7h16M4 12h16M4 17h16"></path>
                <path class="mobile-close-mark" d="m6 6 12 12M18 6 6 18"></path>
            </svg>
        </button>
    </div>
    <div id="sidebar-menu" class="sidebar-menu" hidden>
        <div class="sidebar-section-label">Workspace</div>
        <nav class="sidebar-nav" aria-label="Main menu">
            <?php foreach ($navigation as $key => [$label, $path, $icon]): ?>
                <a href="<?= APP_BASE . $path ?>"<?= ($activePage ?? '') === $key ? ' aria-current="page"' : '' ?> title="<?= e($label) ?>">
                    <span class="nav-icon" aria-hidden="true"><?= $icon ?></span><span class="nav-label"><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">Universiti Sains Malaysia</div>
    </div>
</aside>

<style>
/* Sidebar branding. */
.sidebar-brand .amdi-sidebar-logo { display:flex; align-items:center; justify-content:center; flex:0 0 48px; width:48px; height:48px; padding:4px; overflow:hidden; border:0; border-radius:12px; background:#fff; box-sizing:border-box; }
.sidebar-brand .amdi-sidebar-logo img { display:block; width:100%; height:100%; object-fit:contain; }
.sidebar-brand-copy { min-width:0; }
.sidebar-brand-copy strong { display:block; font-size:15px; line-height:1.35; }
.sidebar-brand-copy > span { display:block; font-size:11px; line-height:1.5; }
@media(max-width:800px) { .sidebar-brand .amdi-sidebar-logo { flex-basis:48px; width:48px; height:48px; } }
</style>

<style> .sidebar-brand-copy strong{overflow-wrap:anywhere} </style>
