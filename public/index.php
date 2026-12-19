<?php

/**
 * Immich Slideshow - Main entry point
 *
 * This script creates a slideshow interface for Immich photo albums.
 * It supports various customization options through GET parameters or environment variables.
 *
 * The page it renders (HTML, CSS and inline JS) must stay ES5/old-browser
 * compatible: it is served to old tablets and iPads.
 */

require_once __DIR__ . '/bootstrap.php';

$configuration = new Configuration();
$controller = new SlideshowController($configuration);
$controller->handle($_GET)->send();
