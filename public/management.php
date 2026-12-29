<?php

require_once __DIR__ . '/bootstrap.php';

header('Cache-Control: no-store');

$configuration = new Configuration();
$auth = new ManagementAuth(
    $configuration->getString(Configuration::MANAGEMENT_USER),
    $configuration->getString(Configuration::MANAGEMENT_PASSWORD)
);

if ($auth->isMisconfigured()) {
    error_log('Management auth misconfigured: MANAGEMENT_USER and MANAGEMENT_PASSWORD must be set together');
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Error: Management UI authentication is misconfigured.';
    exit;
}

if ($auth->isEnabled()) {
    [$auth_user, $auth_password] = ManagementAuth::credentialsFromServer($_SERVER);
    if (!$auth->verify($auth_user, $auth_password)) {
        http_response_code(401);
        header('WWW-Authenticate: Basic realm="Immich Slideshow Management", charset="UTF-8"');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Error: Authentication required.';
        exit;
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    session_name('immich_slideshow_management');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $https,
    ]);
    if (!session_start()) {
        error_log('Unable to start management session');
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Error: Unable to start management session.';
        exit;
    }
}

$csrf_token = $_SESSION['csrf_token'] ?? null;
if (!is_string($csrf_token) || $csrf_token === '') {
    $csrf_token = ManagementAuth::generateCsrfToken();
    $_SESSION['csrf_token'] = $csrf_token;
}

$message = ManagementFlash::pull() ?? '';
$diagnostics = null;
$action = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && is_string($_POST['action'])) {
    $action = $_POST['action'];
}

if ($action === 'update' || $action === 'reset' || $action === 'diagnostics' || $action === 'unhide') {
    if (!ManagementAuth::verifyCsrfToken($csrf_token, $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $message = 'Error: Invalid or missing CSRF token. Reload the page and try again.';
    } elseif ($action === 'update') {
        $settings = ManagementSettings::fromPost($_POST);

        if (!$settings->isValid()) {
            $message = (string)$settings->error;
        } else {
            try {
                Configuration::save($settings->toConfiguration());
                ManagementFlash::set('Settings saved');
                header('Location: management.php', true, 303);
                exit;
            } catch (Throwable $e) {
                error_log('Unable to save configuration: ' . $e->getMessage());
                $message = 'Error: Unable to save configuration';
            }
        }
    } elseif ($action === 'unhide') {
        try {
            $unhide_id = isset($_POST['asset']) && is_string($_POST['asset']) ? $_POST['asset'] : '';
            if ($unhide_id === 'all') {
                (new HiddenPhotos())->clear();
            } else {
                (new HiddenPhotos())->remove($unhide_id);
            }
            ManagementFlash::set('Hidden photos updated');
            header('Location: management.php', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('Unable to restore hidden photos: ' . $e->getMessage());
            $message = 'Error: Unable to restore hidden photos';
        }
    } elseif ($action === 'reset') {
        try {
            Configuration::delete();
            ManagementFlash::set('Saved settings removed; using environment configuration');
            header('Location: management.php', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('Unable to reset configuration: ' . $e->getMessage());
            $message = 'Error: Unable to reset configuration';
        }
    } else {
        $diagnostics = (new ImmichDiagnostics($configuration))->run();
    }
}

$configuration = new Configuration();

// Configuration parameters with validation
$immich_url = $configuration->get(Configuration::IMMICH_URL);
$immich_api_key = $configuration->get(Configuration::IMMICH_API_KEY);

$albums = [];
$favorites_thumbnail_asset_id = null;

try {
    // Initialize API and fetch albums
    $api = new ImmichApi($immich_url, $immich_api_key);
    $albums = $api->getAlbums();

    try {
        $favorites_thumbnail_asset_id = $api->getFirstFavoriteAssetId();
    } catch (Exception $e) {
        // The favorites card is still shown with a placeholder thumbnail
        error_log('Warning: Unable to fetch favorites thumbnail - ' . $e->getMessage());
    }
} catch (Throwable $e) {
    error_log('Unable to fetch albums: ' . $e->getMessage());
    $message = 'Error: Unable to fetch albums';
}

// Get configuration using the shared defaults
$album_ids = empty($configuration->get(Configuration::ALBUM_ID)) ? [] : explode(',', $configuration->get(Configuration::ALBUM_ID));
$duration = SettingsSchema::duration($configuration->get(Configuration::CAROUSEL_DURATION));
$random = SettingsSchema::booleanString(
    $configuration->get(Configuration::RANDOM_ORDER),
    SettingsSchema::DEFAULT_RANDOM_ORDER
);
$crop = SettingsSchema::booleanString($configuration->get(Configuration::CROP), SettingsSchema::DEFAULT_CROP);
$orientation = SettingsSchema::orientation($configuration->get(Configuration::ORIENTATION));
$image_quality = SettingsSchema::imageQuality($configuration->get(Configuration::IMAGE_QUALITY));
$background_color = SettingsSchema::background($configuration->get(Configuration::BACKGROUND_COLOR));
$status_bar_style = SettingsSchema::statusBar($configuration->get(Configuration::STATUS_BAR_STYLE));
$extra_sources = implode(', ', array_filter(array_map('trim', $album_ids), [SourceParser::class, 'isExtraSource']));
$transition = (string)SettingsSchema::transition($configuration->get(Configuration::TRANSITION_SECONDS));
$show_info = SettingsSchema::boolean(
    $configuration->get(Configuration::SHOW_INFO),
    SettingsSchema::DEFAULT_SHOW_INFO
);
$show_clock = SettingsSchema::boolean(
    $configuration->get(Configuration::SHOW_CLOCK),
    SettingsSchema::DEFAULT_SHOW_CLOCK
);
$show_controls = SettingsSchema::boolean(
    $configuration->get(Configuration::SHOW_CONTROLS),
    SettingsSchema::DEFAULT_SHOW_CONTROLS
);
$hidden_photos = [];
try {
    $hidden_photos = array_reverse((new HiddenPhotos())->all());
} catch (Throwable $e) {
    error_log($e->getMessage());
}
$restrict_to_enabled = SettingsSchema::boolean(
    $configuration->get(Configuration::RESTRICT_TO_ENABLED),
    SettingsSchema::DEFAULT_RESTRICT_TO_ENABLED
);
$active_hours = SettingsSchema::parseActiveHours($configuration->get(Configuration::ACTIVE_HOURS));
$schedule_on = $active_hours !== null;
$active_from = $active_hours['from'] ?? SettingsSchema::DEFAULT_ACTIVE_FROM;
$active_to = $active_hours['to'] ?? SettingsSchema::DEFAULT_ACTIVE_TO;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, height=device-height, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, minimal-ui"/>
    <title>Immich Slideshow Management</title>
    <link rel="shortcut icon" type="image/x-icon" href="assets/favicon.ico?v=<?php echo filemtime('assets/favicon.ico'); ?>"/>
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-icon-180.png?v=<?php echo filemtime('assets/apple-icon-180.png'); ?>"/>
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png?v=<?php echo filemtime('assets/favicon-32.png'); ?>"/>
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16.png?v=<?php echo filemtime('assets/favicon-16.png'); ?>"/>
    <link rel="stylesheet" href="assets/management.css?v=<?php echo filemtime('assets/management.css'); ?>"/>
</head>
<body>
<div class="container">
    <?php if (!$auth->isEnabled()): ?>
        <div id="auth-warning" class="alert alert-warning" role="alert">
            <strong>Warning:</strong> Management authentication is disabled because MANAGEMENT_USER and MANAGEMENT_PASSWORD are not set. Anyone who can reach this page can change the slideshow settings. Set both variables to protect it.
        </div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div id="status-message" class="alert <?= (strpos($message, 'Error') !== false) ? 'alert-error' : 'alert-success' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="top-bar">
        <h1>Select albums</h1>
        <div class="top-actions">
            <a class="btn-secondary" href="./" target="_blank" rel="noopener">Open slideshow</a>
            <form method="POST" class="diagnostics-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <button type="submit" name="action" value="diagnostics" class="btn-secondary">Test Immich connection</button>
            </form>
        </div>
    </div>

    <?php if ($diagnostics !== null): ?>
        <section id="diagnostics" class="diagnostics">
            <h2>Connection diagnostics</h2>
            <ul>
                <?php foreach ($diagnostics as $check): ?>
                    <li class="<?= $check['ok'] ? 'diag-ok' : 'diag-error' ?>">
                        <?= htmlspecialchars($check['label']) ?>: <strong><?= $check['ok'] ? 'OK' : 'Failed' ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($hidden_photos !== []): ?>
        <details id="hidden-photos" class="diagnostics">
            <summary>Hidden photos (<?= count($hidden_photos) ?>)</summary>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="action" value="unhide">
                <p><button type="submit" name="asset" value="all" class="btn-secondary" onclick="return confirm('Show all hidden photos again?')">Show all again</button></p>
                <div class="album-grid">
                    <?php foreach ($hidden_photos as $hidden_id): ?>
                        <button type="submit" name="asset" value="<?= htmlspecialchars($hidden_id) ?>" class="album-card">
                            <img src="thumbnail.php?asset=<?= rawurlencode($hidden_id) ?>" loading="lazy" alt="">
                            <p>Show again</p>
                        </button>
                    <?php endforeach; ?>
                </div>
            </form>
        </details>
    <?php endif; ?>

    <div class="album-toolbar">
        <input type="search" id="album-filter" placeholder="Search albums..." aria-label="Search albums">
        <div class="album-toolbar-actions">
            <button type="button" id="select-visible" class="btn-secondary">Select visible</button>
            <button type="button" id="clear-visible" class="btn-secondary">Clear visible</button>
        </div>
        <span id="selection-count" class="selection-count" aria-live="polite"></span>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <div class="album-grid">
            <?php
                $favorites_id = Configuration::FAVORITES_ID;
                $favorites_thumbnail = $favorites_thumbnail_asset_id
                    ? 'thumbnail.php?asset=' . rawurlencode($favorites_thumbnail_asset_id)
                    : 'assets/apple-icon-180.png';
                $favorites_checked = in_array($favorites_id, $album_ids) ? 'checked' : '';
            ?>
            <label for="<?= $favorites_id ?>" class="album-option">
                <input type="checkbox" name="album_ids[]" id="<?= $favorites_id ?>" value="<?= $favorites_id ?>" class="album-checkbox" <?= $favorites_checked ?>>
                <div class="album-card">
                    <div class="checkmark">✓</div>
                    <img src="<?= htmlspecialchars($favorites_thumbnail) ?>" loading="lazy" alt="">
                    <p>⭐ Favorites</p>
                </div>
            </label>
            <?php foreach ($albums as $album):
                $albumId = (string)$album['id'];
                $assetId = $album['albumThumbnailAssetId'] ?? null;
                $thumbnailUrl = $assetId
                    ? 'thumbnail.php?asset=' . rawurlencode((string)$assetId)
                    : 'assets/apple-icon-180.png';

                // Check if THIS album ID exists in our saved array
                $checked = in_array($albumId, $album_ids) ? 'checked' : '';
            ?>
                <label for="<?= htmlspecialchars($albumId) ?>" class="album-option">
                    <input type="checkbox" name="album_ids[]" id="<?= htmlspecialchars($albumId) ?>" value="<?= htmlspecialchars($albumId) ?>" class="album-checkbox" <?= $checked ?>>
                    <div class="album-card">
                        <div class="checkmark">✓</div>
                        <img src="<?= htmlspecialchars($thumbnailUrl) ?>" loading="lazy" alt="">
                        <p><?= htmlspecialchars((string)$album['albumName']) ?></p>
                    </div>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="extra-sources">
            <label for="extra_sources">Other sources (optional, comma separated)</label>
            <input type="text" name="extra_sources" id="extra_sources" value="<?= htmlspecialchars($extra_sources) ?>"
                   placeholder="since:2024-01-01, range:2024-01-01..2024-12-31, tag:Family">
            <small>Photos taken since a date, within a date range, or with an Immich tag. Combined with the albums selected above.</small>
        </div>

        <div class="footer">
            <div class="field-error" id="selection-error" role="alert"></div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="duration">Duration (seconds)</label>
                    <input type="number" name="duration" id="duration" value="<?= $duration ?>">
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="random">Random order</label>
                    <select name="random" id="random">
                        <option value="true" <?= ($random === 'true') ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= ($random === 'false') ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="crop">Crop to screen</label>
                    <select name="crop" id="crop">
                        <option value="true" <?= ($crop === 'true') ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= ($crop === 'false') ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="orientation">Orientation</label>
                    <select name="orientation" id="orientation">
                        <option value="all" <?= ($orientation) === 'all' ? 'selected' : '' ?>>All</option>
                        <option value="landscape" <?= ($orientation) === 'landscape' ? 'selected' : '' ?>>Landscape</option>
                        <option value="portrait" <?= ($orientation) === 'portrait' ? 'selected' : '' ?>>Portrait</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="image_quality">Image quality</label>
                    <select name="image_quality" id="image_quality">
                        <option value="preview" <?= ($image_quality) === 'preview' ? 'selected' : '' ?>>Preview (recommended)</option>
                        <option value="fullsize" <?= ($image_quality) === 'fullsize' ? 'selected' : '' ?>>Full size</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="background_color">Background color</label>
                    <input type="color" name="background_color" id="background_color" />
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="status_bar_style">iOS status bar style</label>
                    <select name="status_bar_style" id="status_bar_style">
                        <option value="black-translucent" <?= ($status_bar_style) === 'black-translucent' ? 'selected' : '' ?>>Black translucent</option>
                        <option value="black" <?= ($status_bar_style) === 'black' ? 'selected' : '' ?>>Black</option>
                        <option value="default" <?= ($status_bar_style) === 'default' ? 'selected' : '' ?>>Default</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="transition">Transition (seconds)</label>
                    <input type="number" name="transition" id="transition" min="0.2" max="10" step="0.1" value="<?= htmlspecialchars($transition) ?>">
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="show_info">Show date and albums</label>
                    <select name="show_info" id="show_info">
                        <option value="true" <?= $show_info ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= !$show_info ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="show_clock">Clock on sleep screen</label>
                    <select name="show_clock" id="show_clock">
                        <option value="true" <?= $show_clock ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= !$show_clock ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="show_controls">On-screen buttons</label>
                    <select name="show_controls" id="show_controls">
                        <option value="true" <?= $show_controls ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= !$show_controls ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="restrict_to_enabled">Restrict clients to enabled sources</label>
                    <select name="restrict_to_enabled" id="restrict_to_enabled">
                        <option value="true" <?= $restrict_to_enabled ? 'selected' : '' ?>>On</option>
                        <option value="false" <?= !$restrict_to_enabled ? 'selected' : '' ?>>Off</option>
                    </select>
                </div>
            </div>
            <div class="flex">
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="schedule">Active hours</label>
                    <select name="schedule" id="schedule" onchange="toggleSchedule()">
                        <option value="off" <?= !$schedule_on ? 'selected' : '' ?>>Always on</option>
                        <option value="on" <?= $schedule_on ? 'selected' : '' ?>>Only between</option>
                    </select>
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="active_from">From</label>
                    <input type="time" name="active_from" id="active_from" value="<?= $active_from ?>">
                </div>
                <div class="flex" style="flex:1; flex-direction: column;">
                    <label for="active_to">To</label>
                    <input type="time" name="active_to" id="active_to" value="<?= $active_to ?>">
                </div>
            </div>
            <div class="flex">
                <button type="submit" name="action" value="update" class="btn-update" onclick="return validateSelection()">Save settings</button>
                <button type="submit" name="action" value="reset" class="btn-reset" onclick="return confirm('Remove saved settings and use the environment configuration?')">Reset to environment</button>
            </div>
        </div>
    </form>
</div>
<script>
    function toggleSchedule() {
        const on = document.getElementById('schedule').value === 'on';
        document.getElementById('active_from').disabled = !on;
        document.getElementById('active_to').disabled = !on;
    }

    function updateSelectionCount() {
        const checkboxes = document.querySelectorAll('.album-checkbox');
        let checked = 0;
        checkboxes.forEach(function (checkbox) {
            if (checkbox.checked) checked++;
        });
        const count = document.getElementById('selection-count');
        if (count) {
            count.textContent = checked + ' of ' + checkboxes.length + ' album' + (checkboxes.length === 1 ? '' : 's') + ' selected';
        }
    }

    function clearSelectionError() {
        const error = document.getElementById('selection-error');
        if (error) {
            error.textContent = '';
        }
    }

    function filterAlbums() {
        const query = document.getElementById('album-filter').value.toLowerCase().trim();
        document.querySelectorAll('.album-option').forEach(function (option) {
            const name = (option.querySelector('p').textContent || '').toLowerCase();
            if (query === '' || name.indexOf(query) !== -1) {
                option.classList.remove('is-hidden');
            } else {
                option.classList.add('is-hidden');
            }
        });
    }

    function setVisibleSelection(checked) {
        document.querySelectorAll('.album-option').forEach(function (option) {
            if (!option.classList.contains('is-hidden')) {
                const checkbox = option.querySelector('.album-checkbox');
                if (checkbox) {
                    checkbox.checked = checked;
                }
            }
        });
        clearSelectionError();
        updateSelectionCount();
    }

    function validateSelection() {
        const checkedCount = document.querySelectorAll('.album-checkbox:checked').length;
        const extra = document.getElementById('extra_sources').value.trim();
        const error = document.getElementById('selection-error');
        if (checkedCount === 0 && extra === '') {
            if (error) {
                error.textContent = 'Please select at least one album or add a source before saving.';
            }
            return false;
        }
        clearSelectionError();
        return true;
    }

    function colorNameToHex(color) {
        const temp = document.createElement('div');
        temp.style.color = color;
        document.body.appendChild(temp);

        const style = window.getComputedStyle(temp).color;
        document.body.removeChild(temp);

        const match = style.match(/\d+/g);
        if (!match || match.length < 3) {
            return '#000000';
        }
        return '#' + match.slice(0, 3).map(function (x) {
            return Number(x).toString(16).padStart(2, '0');
        }).join('');
    }

    // Wait for the page to load
    window.addEventListener('load', function() {
        const message = document.getElementById('status-message');
        if (message) {
            // Wait 3 seconds, then start fading
            setTimeout(function () {
                message.style.transition = 'opacity 1s ease';
                message.style.opacity = '0';

                // Fully remove it from the layout after the fade
                setTimeout(function () {
                    message.style.display = 'none';
                }, 1000);
            }, 3000);
        }

        toggleSchedule();

        const hex = colorNameToHex("<?= $background_color ?>");
        document.querySelector('#background_color').value = hex;

        const filter = document.getElementById('album-filter');
        if (filter) {
            filter.addEventListener('input', filterAlbums);
        }
        const selectVisible = document.getElementById('select-visible');
        if (selectVisible) {
            selectVisible.addEventListener('click', function () { setVisibleSelection(true); });
        }
        const clearVisible = document.getElementById('clear-visible');
        if (clearVisible) {
            clearVisible.addEventListener('click', function () { setVisibleSelection(false); });
        }
        document.querySelectorAll('.album-checkbox').forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                clearSelectionError();
                updateSelectionCount();
            });
        });
        const extraSources = document.getElementById('extra_sources');
        if (extraSources) {
            extraSources.addEventListener('input', clearSelectionError);
        }
        updateSelectionCount();
    });
</script>
</body>
</html>
