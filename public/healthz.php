<?php

// Liveness probe: only checks that Nginx + PHP can serve the application.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo 'ok';
