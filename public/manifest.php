<?php

require_once __DIR__ . '/bootstrap.php';

$configuration = new Configuration();
$controller = new SlideshowController($configuration);
$controller->manifest($_GET)->send();
