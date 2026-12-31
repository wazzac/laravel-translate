<?php

namespace Wazza\DomTranslate\Controllers\ApiTranslate;

use GuzzleHttp\Client;
use Wazza\DomTranslate\Contracts\CloudTranslateBatchInterface;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Exceptions\CloudTranslateException;
use Exception;

/**
 * Azure Cognitive Translator v3 implementation.
 *
 * Requires an Azure Cognitive Services subscription key.
 * @see https://docs.microsoft.com/en-us/azure/cognitive-services/translator/
 */
class BingTranslate implements CloudTranslateBatchInterface
{
    /**
     * The domt_languages table holds Google's language codes. These are the ones that Azure names differently.
     * @see https://learn.microsoft.com/en-us/azure/ai-services/translator/language-support
     */
    private const LANGUAGE_CODES = [
        'zh-CN' => 'zh-Hans',
        'zh-TW' => 'zh-Hant',
        'iw'    => 'he',
        'tl'    => 'fil',
        'no'    => 'nb',
        'sr'    => 'sr-Cyrl',
    ];

    protected array $defaultProvider;

    protected Client $client;

    /**
     * Constructor to set the config file.
     */
    public function __construct(?Client $client = null)
    {
        $this->client = $client ?? new Client();
        $this->defaultProvider = config('dom_translate.api.bing');
    }

    /**
     * Initiate a translate API request via Azure Cognitive Translator v3.
     *
     * @param string|null $phrase   The phrase to translate.
     * @param string|null $langdest Destination language code (ISO-639-1).
     * @param string|null $langsrc  Source language code (ISO-639-1).
     * @throws Exception
     */
    public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
    {
        return $this->request([$phrase], $langdest, $langsrc)[0];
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
     * @param array<int, string|null> $phrases
     * @return array<int, string> The translations, in the order of the phrases.
     * @throws Exception
     */
    private function request(array $phrases, ?string $langdest, ?string $langsrc): array
    {
        LogController::log('notice', 2, '[Bing] Translate API request initiated.');

        if (empty($this->defaultProvider['key'])) {
            throw new Exception('[Bing] No API key is configured.');
        }

        $headers = [
            'Ocp-Apim-Subscription-Key' => $this->defaultProvider['key'],
            'Content-Type'              => 'application/json',
            'Accept'                    => 'application/json',
        ];

        if (!empty($this->defaultProvider['region'])) {
            $headers['Ocp-Apim-Subscription-Region'] = $this->defaultProvider['region'];
        }

        $response = $this->client->request(
            $this->defaultProvider['action'],
            $this->defaultProvider['endpoint'],
            [
                'http_errors'     => false,
                'timeout'         => (float) config('dom_translate.http.timeout', 10),
                'connect_timeout' => (float) config('dom_translate.http.connect_timeout', 5),
                'query' => [
                    'api-version' => '3.0',
                    'from'        => self::LANGUAGE_CODES[$langsrc] ?? $langsrc,
                    'to'          => self::LANGUAGE_CODES[$langdest] ?? $langdest,
                ],
                'headers' => $headers,
                'json' => array_map(fn (?string $phrase) => ['Text' => $phrase], $phrases),
            ]
        );

        if ($response->getStatusCode() !== 200) {
            throw CloudTranslateException::fromResponse('Bing', $response, $this->defaultProvider['key']);
        }

        $responseBody = json_decode((string) $response->getBody(), true);
        LogController::log('notice', 3, '[Bing] API response:', $responseBody ?? []);

        $translations = [];
        foreach ($responseBody ?? [] as $item) {
            if (isset($item['translations'][0]['text'])) {
                $translations[] = $item['translations'][0]['text'];
            }
        }

        if (count($translations) !== count($phrases)) {
            throw new Exception('No translation returned from the Bing/Azure API.');
        }

        LogController::log('notice', 1, '[Bing] Translation located via API.');

        return $translations;
    }
}
