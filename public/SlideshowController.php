<?php

/**
 * Handles one slideshow page request and returns a Response.
 */
class SlideshowController {
    public const RETRY_AFTER = 15;

    private Configuration $configuration;
    private ?SlideshowService $service;
    /** @var callable(string): void */
    private $logger;

    public function __construct(
        Configuration $configuration,
        ?SlideshowService $service = null,
        ?callable $logger = null
    ) {
        $this->configuration = $configuration;
        $this->service = $service;
        $this->logger = $logger ?? static function (string $message): void {
            error_log($message);
        };
    }

    /**
     * @param array<string, mixed> $query
     */
    public function handle(array $query): Response {
        try {
            $options = SlideshowOptions::fromInput($query, $this->configuration);
        } catch (SourceNotAllowedException $e) {
            return new Response(403, ['Cache-Control' => 'no-store'], 'Error: ' . $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return Response::text(400, 'Error: ' . $e->getMessage());
        }

        try {
            $photos = $this->resolveService()->getPhotos($options);
        } catch (SlideshowException $e) {
            ($this->logger)('Slideshow error: ' . $e->getMessage());
            return $this->retryResponse($options);
        } catch (\Throwable $e) {
            ($this->logger)('Unexpected slideshow error: ' . $e->getMessage());
            return $this->retryResponse($options);
        }

        return new Response(200, [], SlideshowView::render($options, $photos));
    }

    /**
     * Returns the photo manifest used by the slideshow to refresh without a
     * full page reload, and by native apps to tell the albums apart.
     *
     * @param array<string, mixed> $query
     */
    public function manifest(array $query): Response {
        try {
            $options = SlideshowOptions::fromInput($query, $this->configuration);
        } catch (SourceNotAllowedException $e) {
            return $this->jsonResponse(403, ['error' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return $this->jsonResponse(400, ['error' => $e->getMessage()]);
        }

        try {
            $manifest = $this->resolveService()->getManifest($options);
        } catch (SlideshowException $e) {
            ($this->logger)('Slideshow manifest error: ' . $e->getMessage());
            return $this->jsonUnavailable();
        } catch (\Throwable $e) {
            ($this->logger)('Unexpected slideshow manifest error: ' . $e->getMessage());
            return $this->jsonUnavailable();
        }

        return $this->jsonResponse(200, $manifest);
    }

    private function resolveService(): SlideshowService {
        return $this->service ?? new SlideshowService(new ImmichApi(
            $this->configuration->getString(Configuration::IMMICH_URL),
            $this->configuration->getString(Configuration::IMMICH_API_KEY)
        ), null, new HiddenPhotos());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonResponse(int $status, array $data): Response {
        $body = json_encode($data);
        if ($body === false) {
            $body = '{}';
        }
        return new Response($status, [
            'Cache-Control' => 'no-store',
            'Content-Type' => 'application/json; charset=utf-8',
        ], $body);
    }

    private function jsonUnavailable(): Response {
        return new Response(503, [
            'Retry-After' => (string)self::RETRY_AFTER,
            'Cache-Control' => 'no-store',
            'Content-Type' => 'application/json; charset=utf-8',
        ], '{"error":"Unable to fetch photos"}');
    }

    private function retryResponse(SlideshowOptions $options): Response {
        return new Response(
            503,
            [
                'Retry-After' => (string)self::RETRY_AFTER,
                'Cache-Control' => 'no-store',
                'Content-Type' => 'text/html; charset=utf-8',
            ],
            SlideshowView::renderRetry(
                self::RETRY_AFTER,
                $options->background,
                $options->statusBarStyle
            )
        );
    }
}
