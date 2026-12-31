<?php

namespace Wazza\DomTranslate\Exceptions;

use Exception;
use Psr\Http\Message\ResponseInterface;

/**
 * The translation API answered with an error. The HTTP status code is the code of the exception.
 */
class CloudTranslateException extends Exception
{
    private const MAX_MESSAGE_LENGTH = 500;

    /**
     * Google and Azure both explain the error in `error.message`.
     *
     * @param string|null $key The API key. Some errors repeat it, and it must not end up in the logs.
     */
    public static function fromResponse(string $provider, ResponseInterface $response, ?string $key = null): self
    {
        $status = $response->getStatusCode();
        $message = "[{$provider}] API error: {$status} {$response->getReasonPhrase()}";

        $body = json_decode((string) $response->getBody(), true);
        $details = $body['error']['message'] ?? null;

        if (is_string($details) && trim($details) !== '') {
            $details = preg_replace('/\s+/', ' ', trim($details));
            $details = empty($key) ? $details : str_replace($key, '[API key]', $details);
            $message .= ' - ' . mb_substr($details, 0, self::MAX_MESSAGE_LENGTH);
        }

        return new self($message, $status);
    }

    /**
     * The key or subscription is refused, which only changes once somebody fixes it.
     */
    public function isRefused(): bool
    {
        return in_array($this->getCode(), [401, 403], true);
    }

    /**
     * Whether other phrases would fail as well. Not the case for a 400, which can be caused by a single phrase.
     */
    public function affectsAllPhrases(): bool
    {
        return $this->isRefused() || $this->getCode() === 429 || $this->getCode() >= 500;
    }
}
