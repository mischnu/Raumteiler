<?php

/*
 * Nur die Abweichungen vom Paket-Standard (vendor/inertiajs/inertia-laravel/config/inertia.php):
 * Unsere Seiten liegen in resources/js/pages (klein). Inertia sucht standardmäßig in
 * „Pages“ – auf macOS fällt das nicht auf, auf Linux (GitHub Actions, Server) schon.
 * Laravel ergänzt fehlende Schlüssel aus der Paket-Konfiguration, daher müssen die
 * hier gesetzten Abschnitte jeweils vollständig sein.
 */

$pagePaths = [resource_path('js/pages')];
$pageExtensions = ['ts', 'vue'];

return [

    'ensure_pages_exist' => false,
    'page_paths' => $pagePaths,
    'page_extensions' => $pageExtensions,

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => $pagePaths,
        'page_extensions' => $pageExtensions,
    ],

];
