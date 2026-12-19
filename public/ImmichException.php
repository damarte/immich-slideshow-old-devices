<?php

class ImmichException extends Exception {
}

class HttpTransportException extends ImmichException {
}

class ImmichHttpException extends ImmichException {
    public function __construct(string $message, private int $statusCode = 0, ?Throwable $previous = null) {
        parent::__construct($message, 0, $previous);
    }

    public function statusCode(): int {
        return $this->statusCode;
    }
}

class ImmichResponseException extends ImmichException {
}

class TagNotFoundException extends ImmichException {
}

class ImageConversionException extends ImmichException {
}

class ImageProcessingException extends ImmichException {
}

class SlideshowException extends ImmichException {
}
