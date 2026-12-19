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
        } catch (InvalidArgumentException $e) {
            return Response::text(400, 'Error: ' . $e->getMessage());
        }

        try {
            $service = $this->service ?? new SlideshowService(new ImmichApi(
                $this->configuration->getString(Configuration::IMMICH_URL),
                $this->configuration->getString(Configuration::IMMICH_API_KEY)
            ));
            $photos = $service->getPhotos($options);
        } catch (SlideshowException $e) {
            ($this->logger)('Slideshow error: ' . $e->getMessage());
            return $this->retryResponse($options);
        } catch (\Throwable $e) {
            ($this->logger)('Unexpected slideshow error: ' . $e->getMessage());
            return $this->retryResponse($options);
        }

        return new Response(200, [], SlideshowView::render($options, $photos));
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
