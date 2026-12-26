<?php

namespace Wazza\DomTranslate\Controllers\ApiTranslate;

use GuzzleHttp\Client;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\LogController;
use Exception;

class GoogleTranslate implements CloudTranslateInterface
{
    protected array $defaultProvider;

    protected Client $client;

    /**
     * Constructor to set the config file.
     */
    public function __construct(?Client $client = null)
    {
        $this->client = $client ?? new Client();
        $this->defaultProvider = config('dom_translate.api.google');
    }

    /**
     * Initiate a translate API request via Google Cloud Translation v2.
     *
     * @param string|null $phrase   The phrase to translate.
     * @param string|null $langdest Destination language code (ISO-639-1).
     * @param string|null $langsrc  Source language code (ISO-639-1).
     * @throws Exception
     */
    public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
    {
        LogController::log('notice', 2, '[Google] Translate API request initiated.');

        if (empty($this->defaultProvider['key'])) {
            throw new Exception('[Google] No API key is configured.');
        }

        $response = $this->client->request(
            $this->defaultProvider['action'],
            $this->defaultProvider['endpoint'],
            [
                'http_errors'     => false,
                'timeout'         => (float) config('dom_translate.http.timeout', 10),
                'connect_timeout' => (float) config('dom_translate.http.connect_timeout', 5),
                'headers' => [
                    'Accept'         => 'application/json',
                    'Content-Type'   => 'application/json',
                    // sent as a header, because the URL ends up in exception messages and thus in the logs
                    'X-goog-api-key' => $this->defaultProvider['key'],
                ],
                'json' => [
                    'target' => $langdest,
                    'source' => $langsrc,
                    'q'      => $phrase,
                ],
            ]
        );

        if ($response->getStatusCode() !== 200) {
            throw new Exception('[Google] API error: ' . $response->getStatusCode() . ' ' . $response->getReasonPhrase());
        }

        $responseBody = json_decode((string) $response->getBody(), true);
        LogController::log('notice', 3, '[Google] API response:', $responseBody ?? []);

        if (!isset($responseBody['data']['translations'][0]['translatedText'])) {
            throw new Exception('No translation returned from the Google API.');
        }

        LogController::log('notice', 1, '[Google] Translation located via API.');

        return $responseBody['data']['translations'][0]['translatedText'];
    }
}
