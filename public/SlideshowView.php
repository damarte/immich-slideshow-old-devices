<?php

/**
 * Renders the slideshow page. Keep the markup, CSS and inline JS ES5/old-browser
 * compatible: this is the page served to old tablets and iPads.
 */
class SlideshowView {
    /**
     * @param array<int, array{id: string, orientation: string}> $photos
     */
    public static function render(SlideshowOptions $options, array $photos): string {
        $status_bar_style = $options->statusBarStyle;
        $background = $options->background;
        $transition = $options->transition;
        $carousel_duration = $options->carouselDuration;
        $show_info = $options->showInfo;
        $show_clock = $options->showClock;
        $show_controls = $options->showControls;
        $active_start = $options->activeHours->start();
        $active_end = $options->activeHours->end();

        $photos_json = json_encode(
            $photos,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($photos_json === false) {
            $photos_json = '[]';
        }

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, height=device-height, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, minimal-ui"/>
    <meta name="mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-status-bar-style" content="<?php echo htmlspecialchars($status_bar_style); ?>"/>
    <meta name="apple-mobile-web-app-status-bar" content="<?php echo htmlspecialchars($status_bar_style); ?>"/>
    <meta name="theme-color" content="<?php echo htmlspecialchars($background); ?>"/>
    <title>Immich Slideshow</title>
    <link rel="shortcut icon" type="image/x-icon" href="assets/favicon.ico?v=<?php echo filemtime(__DIR__ . '/assets/favicon.ico'); ?>"/>
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-icon-180.png?v=<?php echo filemtime(__DIR__ . '/assets/apple-icon-180.png'); ?>"/>
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png?v=<?php echo filemtime(__DIR__ . '/assets/favicon-32.png'); ?>"/>
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16.png?v=<?php echo filemtime(__DIR__ . '/assets/favicon-16.png'); ?>"/>
    <link rel="stylesheet" href="assets/main.css?v=<?php echo filemtime(__DIR__ . '/assets/main.css'); ?>"/>
    <script src="assets/main.js?v=<?php echo filemtime(__DIR__ . '/assets/main.js'); ?>"></script>
    <style>
        html, body {
            background-color: <?php echo htmlspecialchars($background); ?>;
        }
        .carousel img {
            -webkit-transition: opacity <?php echo $transition; ?>s ease-in-out;
            transition: opacity <?php echo $transition; ?>s ease-in-out;
        }
        .photo-info {
            -webkit-transition: opacity <?php echo min($transition, 1.5); ?>s ease-in-out;
            transition: opacity <?php echo min($transition, 1.5); ?>s ease-in-out;
        }
    </style>
</head>
<body>
    <div class="carousel">
        <a href="#" id="current-link">
            <img src="assets/apple-icon-180.png" id="current-img" alt="Current slideshow image"/>
            <img src="assets/apple-icon-180.png" id="next-img" alt="Next slideshow image"/>
        </a>
    </div>
    <img src="assets/pause.png" alt="Pause icon" class="pause-icon" id="pause-icon"/>
    <div class="sleep-screen" id="sleep-screen">
        <?php if ($show_clock): ?>
            <div class="sleep-clock" id="sleep-clock">
                <span id="sleep-time"></span>
                <span id="sleep-date"></span>
            </div>
        <?php endif; ?>
    </div>
    <div class="photo-info" id="photo-info"><span id="photo-date"></span><span id="photo-albums"></span></div>
    <?php if ($show_controls): ?>
        <div class="controls" id="controls">
            <button type="button" id="btn-hide" aria-label="Hide photo">
                <svg viewBox="0 0 24 24" width="30" height="30"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M4 3l16 18"/></svg>
                <span>OK?</span>
            </button>
            <button type="button" id="btn-prev" aria-label="Previous photo">
                <svg viewBox="0 0 24 24" width="30" height="30"><path d="M15 4l-8 8 8 8"/></svg>
            </button>
            <button type="button" id="btn-next" aria-label="Next photo">
                <svg viewBox="0 0 24 24" width="30" height="30"><path d="M9 4l8 8-8 8"/></svg>
            </button>
        </div>
    <?php endif; ?>
    <script>
        initSlideshow({
            photos: <?php echo $photos_json; ?>,
            duration: <?php echo $carousel_duration; ?>,
            transition: <?php echo $transition; ?>,
            showInfo: <?php echo $show_info ? 'true' : 'false'; ?>,
            showClock: <?php echo $show_clock ? 'true' : 'false'; ?>,
            activeStart: <?php echo $active_start === null ? 'null' : $active_start; ?>,
            activeEnd: <?php echo $active_end === null ? 'null' : $active_end; ?>
        });

        document.onkeydown = function(e) {
        e = e || window.event;
        var keyCode = e.keyCode || e.which;

        switch(keyCode) {
            // --- REFRESH (Up Arrow) ---
            case 38: 
                // Remote: Manual Refresh
                window.location.reload();
                break;

            // --- FORWARD (Right Arrow & Down Arrow) ---
            case 39: // Right Arrow
            case 40: // Down Arrow
                if (typeof nextImage === 'function') {
                    nextImage();
                }
                break;

            // --- BACKWARD (Left Arrow) ---
            case 37: // Left Arrow
                if (typeof previousImage === 'function') {
                    previousImage();
                } else {
                    window.location.reload();
                }
                break;

            // --- CENTER (Enter / OK) ---
            case 13: // Enter
                if (typeof togglePause === 'function') {
                    togglePause();
                }
                break;
        }
    };
    </script>
</body>
</html>
        <?php
        return (string)ob_get_clean();
    }

    /**
     * Minimal retry page for old browsers when the slideshow cannot be loaded.
     */
    public static function renderRetry(
        int $retrySeconds = 15,
        string $background = '#000000',
        string $statusBarStyle = 'black-translucent'
    ): string {
        $retrySeconds = max(1, $retrySeconds);
        $background = htmlspecialchars($background, ENT_QUOTES, 'UTF-8');
        $statusBarStyle = htmlspecialchars($statusBarStyle, ENT_QUOTES, 'UTF-8');

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, height=device-height, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, minimal-ui"/>
    <meta name="mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-capable" content="yes"/>
    <meta name="apple-mobile-web-app-status-bar-style" content="<?php echo $statusBarStyle; ?>"/>
    <meta name="theme-color" content="<?php echo $background; ?>"/>
    <meta http-equiv="refresh" content="<?php echo $retrySeconds; ?>"/>
    <title>Immich Slideshow</title>
    <style>
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            background-color: <?php echo $background; ?>;
            color: #ffffff;
            font-family: sans-serif;
        }
        .retry-message {
            position: absolute;
            top: 45%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 24px;
            padding: 0 20px;
        }
        .retry-hint {
            display: block;
            margin-top: 10px;
            font-size: 16px;
            opacity: 0.7;
        }
    </style>
</head>
<body>
    <div class="retry-message">
        No se pudo cargar el slideshow.
        <span class="retry-hint">Reintentando en <?php echo $retrySeconds; ?> segundos...</span>
    </div>
</body>
</html>
        <?php
        return (string)ob_get_clean();
    }
}
