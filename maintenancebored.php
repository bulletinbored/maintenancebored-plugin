<?php
/**
 * Plugin Name: maintenancebored
 * Version: 1.0.0
 * Author: bulletinbored contributors
 * Description: Coming soon / maintenance switch for bulletinbored.
 * License: 0BSD
 */

declare(strict_types=1);

/** Escape text only when rendering HTML. */
function maintenancebored_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function maintenancebored_settings(): array
{
    global $pluginManager;
    $defaults = [
        'active' => true,
        'mode' => 'coming-soon',
        'site_name' => 'Il mio forum',
        'tagline' => 'La tua community.',
        'headline' => 'Siamo quasi pronti.',
        'message' => 'Stiamo preparando qualcosa di nuovo. Torna presto a trovarci.',
    ];
    foreach ($defaults as $key => $default) {
        $defaults[$key] = $pluginManager->getSetting('maintenancebored', $key, $default);
    }
    return $defaults;
}

function maintenancebored_request_path(): string
{
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $base = trim((string)parse_url((string)base_url(), PHP_URL_PATH), '/');
    $path = '/' . ltrim($path, '/');
    if ($base !== '') {
        $prefix = '/' . $base;
        if ($path === $prefix) {
            $path = '/';
        } elseif (str_starts_with($path, $prefix . '/')) {
            $path = substr($path, strlen($prefix));
        }
    }
    return rtrim($path, '/') ?: '/';
}

/**
 * Login must remain accessible while the public forum is gated.
 * For all other paths, the admin is the only bypass; never trust a URL token.
 */
function maintenancebored_can_pass(): bool
{
    $path = maintenancebored_request_path();
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if (function_exists('is_logged_in') && is_logged_in() && function_exists('is_admin') && is_admin()) {
        return true;
    }

    if (in_array($path, ['/login', '/forgot-password', '/reset-password'], true)
        && in_array($method, ['GET', 'POST'], true)) {
        return true;
    }

    // Let an existing session be terminated even during maintenance.
    return $path === '/logout' && $method === 'POST';
}

/** Called by plugin bootstrap, before the core router has registered its routes. */
function maintenancebored_gate(): void
{
    $settings = maintenancebored_settings();
    if (empty($settings['active'])) {
        return;
    }
    header('Cache-Control: no-store, private, max-age=0');
    header('Vary: Cookie', false);
    if (maintenancebored_can_pass()) {
        return;
    }

    $mode = $settings['mode'] === 'maintenance' ? 'maintenance' : 'coming-soon';
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $status = $mode === 'maintenance' || !in_array($method, ['GET', 'HEAD'], true) ? 503 : 200;
    http_response_code($status);
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    if ($status === 503) {
        header('Retry-After: 3600');
    }

    $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
    $path = maintenancebored_request_path();
    $isJson = str_starts_with($path, '/api/') || str_contains($accept, 'application/json');
    if ($isJson) {
        http_response_code(503);
        header('Retry-After: 3600');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Service temporarily unavailable'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $siteName = maintenancebored_e((string)$settings['site_name']);
    $tagline = maintenancebored_e((string)$settings['tagline']);
    $headline = maintenancebored_e((string)$settings['headline']);
    $message = nl2br(maintenancebored_e((string)$settings['message']), false);
    $base = rtrim((string)base_url(), '/');
    $stylesheet = maintenancebored_e($base . '/plugins/maintenancebored/assets/coming-soon.css');
    $loginUrl = maintenancebored_e($base . '/login');
    $eyebrow = $mode === 'maintenance' ? 'STIAMO LAVORANDO AL SITO' : 'COMING SOON';
    $metaDescription = maintenancebored_e(strip_tags((string)$settings['message']));
    ?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="theme-color" content="#f5f5f5">
    <meta name="description" content="<?= $metaDescription ?>">
    <title><?= $siteName ?> — <?= $mode === 'maintenance' ? 'Manutenzione' : 'In arrivo' ?></title>
    <link rel="stylesheet" href="<?= $stylesheet ?>">
</head>
<body class="comingsoon-page">
    <main class="cs-shell">
        <section class="cs-panel" aria-labelledby="cs-headline">
            <div class="cs-topline">
                <div class="cs-mark" aria-hidden="true">
                    <svg viewBox="0 0 64 64" role="img" focusable="false">
                        <rect x="10" y="14" width="44" height="36" rx="6" fill="none" stroke="currentColor" stroke-width="3.5"/>
                        <path d="M20 26h24M20 34h24M20 42h14" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/>
                    </svg>
                </div>
                <span class="cs-wordmark"><?= $siteName ?></span>
            </div>
            <div class="cs-center">
                <span class="cs-status"><span class="cs-status-dot"></span><?= maintenancebored_e($eyebrow) ?></span>
                <h1 id="cs-headline"><?= $headline ?></h1>
                <p class="cs-lead"><?= $message ?></p>
                <div class="cs-rule" aria-hidden="true"><span></span><span></span><span></span></div>
                <p class="cs-tagline"><?= $tagline ?></p>
            </div>
            <div class="cs-bottom">
                <span>Una community indipendente.</span>
                <a href="<?= $loginUrl ?>">Accesso amministratori</a>
            </div>
        </section>
    </main>
</body>
</html>
<?php
    exit;
}

/** Custom route: authorization is explicit because PluginManager route middleware is not applied. */
function maintenancebored_admin(): array
{
    global $pluginManager;
    if (!function_exists('is_logged_in') || !is_logged_in() || !function_exists('is_admin') || !is_admin()) {
        return ['status' => 403, 'body' => 'Forbidden', 'headers' => ['Content-Type: text/plain; charset=utf-8']];
    }

    $error = '';
    $success = '';
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
        if (!function_exists('csrf_validate_request') || !csrf_validate_request()) {
            $error = 'Token CSRF non valido. Ricarica la pagina e riprova.';
        } else {
            $allowedModes = ['coming-soon', 'maintenance'];
            $mode = (string)($_POST['mode'] ?? 'coming-soon');
            $mode = in_array($mode, $allowedModes, true) ? $mode : 'coming-soon';
            $fields = [
                'active' => isset($_POST['active']) && $_POST['active'] === '1',
                'mode' => $mode,
                'site_name' => maintenancebored_trim((string)($_POST['site_name'] ?? ''), 80),
                'tagline' => maintenancebored_trim((string)($_POST['tagline'] ?? ''), 160),
                'headline' => maintenancebored_trim((string)($_POST['headline'] ?? ''), 180),
                'message' => maintenancebored_trim((string)($_POST['message'] ?? ''), 1000),
            ];
            if ($fields['site_name'] === '' || $fields['headline'] === '') {
                $error = 'Il nome del sito e il titolo sono obbligatori.';
            } else {
                foreach ($fields as $key => $value) {
                    $pluginManager->setSetting('maintenancebored', $key, $value);
                }
                $success = 'Impostazioni salvate. La modifica è immediata.';
            }
        }
    }

    $s = maintenancebored_settings();
    $esc = 'maintenancebored_e';
    $base = rtrim((string)base_url(), '/');
    $token = function_exists('generate_csrf_token') ? generate_csrf_token() : '';
    ob_start();
    require_once dirname(__DIR__, 2) . '/views/admin_header.php';
    render_admin_header('maintenancebored');
    ?>
    <div class="page-head">
        <div>
            <h1 class="page-title">maintenancebored</h1>
            <p class="page-subtitle">Gestisci la visibilità pubblica del forum.</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-outline-secondary" href="<?= $esc($base . '/') ?>"><i class="fas fa-house me-1"></i> Vai al sito</a>
        </div>
    </div>

    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= $esc($error) ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= $esc($success) ?></div><?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header">
            <h5 class="card-title mb-0"><i class="fas fa-screwdriver-wrench me-2"></i>Manutenzione e pre-lancio</h5>
        </div>
        <div class="card-body">
            <div class="alert <?= !empty($s['active']) ? 'alert-warning' : 'alert-success' ?>" role="status">
                <strong><?= !empty($s['active']) ? 'Pagina pubblica attiva' : 'Forum aperto al pubblico' ?></strong>
                <?php if (!empty($s['active'])): ?>
                    <span> — <?= $s['mode'] === 'maintenance' ? 'Manutenzione' : 'Coming soon' ?>. Gli amministratori continuano a vedere il forum completo.</span>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= $esc($base . '/admin/maintenancebored') ?>">
                <input type="hidden" name="csrf_token" value="<?= $esc($token) ?>">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" id="active" name="active" value="1" <?= !empty($s['active']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="active">Attiva la pagina pubblica</label>
                </div>
                <div class="form-text mb-4">Per verificare la pagina, apri il sito in una finestra in incognito. Puoi sempre accedere tramite /login.</div>
                <div class="mb-3">
                    <label class="form-label" for="mode">Modalità</label>
                    <select class="form-select" id="mode" name="mode">
                        <option value="coming-soon" <?= $s['mode'] === 'coming-soon' ? 'selected' : '' ?>>Coming soon — HTTP 200, noindex</option>
                        <option value="maintenance" <?= $s['mode'] === 'maintenance' ? 'selected' : '' ?>>Manutenzione — HTTP 503</option>
                    </select>
                </div>
                <div class="mb-3"><label class="form-label" for="site_name">Nome del sito</label><input class="form-control" id="site_name" name="site_name" maxlength="80" required value="<?= $esc((string)$s['site_name']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="tagline">Payoff</label><input class="form-control" id="tagline" name="tagline" maxlength="160" value="<?= $esc((string)$s['tagline']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="headline">Titolo principale</label><input class="form-control" id="headline" name="headline" maxlength="180" required value="<?= $esc((string)$s['headline']) ?>"></div>
                <div class="mb-3"><label class="form-label" for="message">Messaggio</label><textarea class="form-control" id="message" name="message" maxlength="1000" rows="5"><?= $esc((string)$s['message']) ?></textarea></div>
                <button class="btn btn-primary" type="submit"><i class="fas fa-save me-1"></i> Salva impostazioni</button>
            </form>
        </div>
    </div>
    <p class="text-muted small mt-3">La pagina protegge le richieste gestite da bulletinbored, non i file statici o gli endpoint PHP autonomi.</p>
    <?php
    require dirname(__DIR__, 2) . '/views/admin_footer.php';
    $html = (string)ob_get_clean();
    return ['status' => 200, 'body' => $html, 'headers' => [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'no-store, private',
    ]];
}

function maintenancebored_trim(string $value, int $maxLength): string
{
    $value = trim($value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }
    return substr($value, 0, $maxLength);
}

/** Use the native Extensions section of the admin sidebar. */
function maintenancebored_admin_sidebar(): void
{
    if (!is_logged_in() || !is_admin()) {
        return;
    }
    $active = maintenancebored_request_path() === '/admin/maintenancebored';
    $url = maintenancebored_e(rtrim((string)base_url(), '/') . '/admin/maintenancebored');
    $label = function_exists('pt') ? pt('maintenancebored', 'sidebar_label') : 'Maintenance';
    if ($label === 'sidebar_label') {
        $label = 'Maintenance';
    }
    echo '<li><a href="' . $url . '" class="' . ($active ? 'active' : '') . '"'
        . ($active ? ' aria-current="page"' : '') . '>'
        . '<i class="fas fa-screwdriver-wrench"></i><span>' . maintenancebored_e($label) . '</span></a></li>';
}

function maintenancebored_init(): void
{
    global $pluginManager;
    if (!isset($pluginManager)) {
        return;
    }

    $pluginManager->addHook('admin_sidebar_items', 'maintenancebored_admin_sidebar');
    $pluginManager->registerRoute('GET', '/admin/maintenancebored', 'maintenancebored_admin');
    $pluginManager->registerRoute('POST', '/admin/maintenancebored', 'maintenancebored_admin');
    maintenancebored_gate();
}
