<?php

namespace Wazza\DomTranslate\Controllers\ApiTranslate;

use GuzzleHttp\Client;
use Wazza\DomTranslate\Contracts\CloudTranslateBatchInterface;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Exceptions\CloudTranslateException;
use Exception;

class GoogleTranslate implements CloudTranslateBatchInterface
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
        return $this->request($phrase, $langdest, $langsrc)[0];
    }

    /**
     * Translate several phrases with one API request.
     *
     * @param array<int|string, string> $phrases The phrases to translate.
     * @param string|null $langdest Destination language code (ISO-639-1).
     * @param string|null $langsrc  Source language code (ISO-639-1).
     * @return array<int|string, string> The translations, with the same keys as the phrases.
     * @throws Exception
     */
    public function cloudTranslateBatch(array $phrases, ?string $langdest = null, ?string $langsrc = null): array
    {
        if ($phrases === []) {
            return [];
        }

        return array_combine(array_keys($phrases), $this->request(array_values($phrases), $langdest, $langsrc));
    }

    /**
     * @param string|array<int, string>|null $phrases One or more phrases.
     * @return array<int, string> The translations, in the order of the phrases.
     * @throws Exception
     */
    private function request(string|array|null $phrases, ?string $langdest, ?string $langsrc): array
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
                    'q'      => $phrases,
                ],
            ]
        );

        if ($response->getStatusCode() !== 200) {
            throw CloudTranslateException::fromResponse('Google', $response, $this->defaultProvider['key']);
        }

        $responseBody = json_decode((string) $response->getBody(), true);
        LogController::log('notice', 3, '[Google] API response:', $responseBody ?? []);

        $translations = array_column($responseBody['data']['translations'] ?? [], 'translatedText');

        if (count($translations) !== count((array) ($phrases ?? ''))) {
            throw new Exception('No translation returned from the Google API.');
        }

        LogController::log('notice', 1, '[Google] Translation located via API.');

        return $translations;
    }
}
