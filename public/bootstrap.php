<?php

/**
 * Loads every application class.
 *
 * Front controllers require this file so the entry points stay tiny and the
 * same class set can be reused by the test bootstrap.
 */

require_once __DIR__ . '/ImmichException.php';
require_once __DIR__ . '/HttpCache.php';
require_once __DIR__ . '/ImageCache.php';
require_once __DIR__ . '/HttpResponse.php';
require_once __DIR__ . '/HttpClient.php';
require_once __DIR__ . '/ImageConverter.php';
require_once __DIR__ . '/ImmichGateway.php';

require_once __DIR__ . '/Configuration.php';
require_once __DIR__ . '/AssetId.php';
require_once __DIR__ . '/HiddenPhotos.php';
require_once __DIR__ . '/Color.php';
require_once __DIR__ . '/SourceParser.php';
require_once __DIR__ . '/ActiveHours.php';
require_once __DIR__ . '/SettingsSchema.php';
require_once __DIR__ . '/CurlHttpClient.php';
require_once __DIR__ . '/GdImageConverter.php';
require_once __DIR__ . '/ImageProcessor.php';
require_once __DIR__ . '/ImmichApi.php';
require_once __DIR__ . '/SourceNotAllowedException.php';
require_once __DIR__ . '/SlideshowOptions.php';
require_once __DIR__ . '/SlideshowService.php';
require_once __DIR__ . '/SlideshowView.php';
require_once __DIR__ . '/SlideshowController.php';
require_once __DIR__ . '/ManagementSettings.php';
require_once __DIR__ . '/ManagementAuth.php';
require_once __DIR__ . '/ManagementFlash.php';
require_once __DIR__ . '/ImmichDiagnostics.php';
require_once __DIR__ . '/Response.php';
